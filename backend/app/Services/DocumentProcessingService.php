<?php

namespace App\Services;

use App\Models\Materi;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Document Processing Module: mengubah file materi menjadi teks (disimpan di materi.teks_hasil).
 *  - pdf          : smalot/pdfparser; bila hampir kosong (hasil scan) -> OCR via pdftoppm + tesseract
 *  - docx / pptx  : ZipArchive + XML (tanpa library tambahan)
 *  - doc / ppt    : best-effort (ambil untaian teks); disarankan konversi ke docx/pptx
 *  - txt          : dibaca langsung
 *  - jpg / png    : OCR tesseract
 * Gagal -> RuntimeException dengan pesan Bahasa Indonesia (disimpan ke catatan_pemrosesan).
 */
class DocumentProcessingService
{
    public const MIN_KARAKTER = 20;

    public function __construct(private readonly FileStorageService $penyimpanan)
    {
    }

    public function ekstrak(Materi $materi): string
    {
        if (! $this->penyimpanan->ada($materi->lokasi_file)) {
            throw new RuntimeException('File materi tidak ditemukan di server. Unggah ulang file materi.');
        }
        $path = $this->penyimpanan->pathAbsolut((string) $materi->lokasi_file);
        $teks = match (strtolower((string) $materi->format_file)) {
            'pdf' => $this->dariPdf($path),
            'docx' => self::dariDocx($path),
            'pptx' => self::dariPptx($path),
            'doc', 'ppt' => self::dariBiner($path),
            'txt' => self::normalisasi((string) file_get_contents($path)),
            'jpg', 'jpeg', 'png' => $this->ocrGambar($path),
            default => throw new RuntimeException('Format file tidak didukung untuk diproses.'),
        };

        $teks = self::bersihkanTeks($teks);
        if (mb_strlen($teks) < self::MIN_KARAKTER) {
            throw new RuntimeException('Teks tidak dapat dibaca dari file ini. Pastikan file berisi teks yang jelas, atau unggah ulang dalam format lain.');
        }

        return $teks;
    }

    // ---------------------------------------------------------------- pembersihan (murni)

    public static function normalisasi(string $teks): string
    {
        if (! mb_check_encoding($teks, 'UTF-8')) {
            $teks = mb_convert_encoding($teks, 'UTF-8', 'Windows-1252');
        }
        // buang BOM
        return preg_replace('/^\xEF\xBB\xBF/', '', $teks) ?? $teks;
    }

    public static function bersihkanTeks(string $teks): string
    {
        $teks = self::normalisasi($teks);
        $teks = str_replace(["\r\n", "\r"], "\n", $teks);
        $teks = preg_replace('/[^\P{C}\n\t]+/u', '', $teks) ?? $teks;   // buang karakter kontrol
        $teks = preg_replace('/[ \t]+/u', ' ', $teks) ?? $teks;
        $teks = preg_replace('/ ?\n ?/u', "\n", $teks) ?? $teks;
        $teks = preg_replace('/\n{3,}/u', "\n\n", $teks) ?? $teks;

        return trim($teks);
    }

    // ---------------------------------------------------------------- DOCX / PPTX (murni)

    public static function xmlKeTeks(string $xml, string $penutupParagraf): string
    {
        $xml = str_replace($penutupParagraf, "\n", $xml);
        $xml = preg_replace('#<(w:br|a:br)\s*/>#', "\n", $xml) ?? $xml;
        $xml = preg_replace('#<w:tab\s*/>#', "\t", $xml) ?? $xml;
        $teks = strip_tags($xml);

        return html_entity_decode($teks, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public static function dariDocx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File DOCX rusak atau tidak dapat dibuka.');
        }
        try {
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
        if ($xml === false) {
            throw new RuntimeException('Isi dokumen DOCX tidak ditemukan.');
        }

        return self::xmlKeTeks($xml, '</w:p>');
    }

    public static function dariPptx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File PPTX rusak atau tidak dapat dibuka.');
        }
        $slide = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nama = (string) $zip->getNameIndex($i);
                if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $nama, $m)) {
                    $slide[(int) $m[1]] = (string) $zip->getFromIndex($i);
                }
            }
        } finally {
            $zip->close();
        }
        if ($slide === []) {
            throw new RuntimeException('Slide tidak ditemukan di dalam file PPTX.');
        }
        ksort($slide);
        $bagian = [];
        foreach ($slide as $no => $xml) {
            $isi = trim(self::xmlKeTeks($xml, '</a:p>'));
            if ($isi !== '') {
                $bagian[] = "Slide $no\n".$isi;
            }
        }

        return implode("\n\n", $bagian);
    }

    // ---------------------------------------------------------------- DOC / PPT lama (best-effort, murni)

    public static function dariBiner(string $path): string
    {
        $data = (string) file_get_contents($path);
        $hasil = [];
        // UTF-16LE (teks Word/PowerPoint lama)
        if (preg_match_all('/(?:[\x20-\x7E\xC0-\xFF]\x00){6,}/', $data, $m)) {
            foreach ($m[0] as $s) {
                $hasil[] = mb_convert_encoding($s, 'UTF-8', 'UTF-16LE');
            }
        }
        // ASCII
        if (preg_match_all('/[\x20-\x7E]{12,}/', $data, $m)) {
            foreach ($m[0] as $s) {
                $hasil[] = $s;
            }
        }
        $teks = implode("\n", array_unique($hasil));
        if (mb_strlen($teks) < self::MIN_KARAKTER) {
            throw new RuntimeException('Format DOC/PPT lama tidak dapat dibaca dengan baik. Simpan ulang sebagai DOCX/PPTX lalu unggah kembali.');
        }

        return $teks;
    }

    // ---------------------------------------------------------------- PDF

    private function dariPdf(string $path): string
    {
        $teks = '';
        if (class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                $teks = (new \Smalot\PdfParser\Parser())->parseFile($path)->getText();
            } catch (\Throwable) {
                $teks = '';
            }
        }
        $teks = self::bersihkanTeks($teks);
        if (mb_strlen($teks) >= 50) {
            return $teks;
        }

        return $this->ocrPdf($path);   // kemungkinan PDF hasil pindai
    }

    // ---------------------------------------------------------------- OCR

    private function jalankan(array $perintah, int $detik): string
    {
        $proses = new Process($perintah);
        $proses->setTimeout($detik);
        try {
            $proses->run();
        } catch (\Throwable) {
            throw new RuntimeException('OCR tidak dapat dijalankan di server. Pasang Tesseract OCR (dan Poppler untuk PDF) atau unggah file berteks.');
        }
        if (! $proses->isSuccessful()) {
            $galat = strtolower($proses->getErrorOutput());
            if ($proses->getExitCode() === 127 || str_contains($galat, 'not found') || str_contains($galat, 'not recognized')) {
                throw new RuntimeException('OCR belum terpasang di server (Tesseract/Poppler). Unggah file yang berisi teks, atau pasang OCR.');
            }
            throw new RuntimeException('Proses OCR gagal dijalankan.');
        }

        return $proses->getOutput();
    }

    private function ocrGambar(string $path): string
    {
        $o = config('studypilot.ocr');

        return $this->jalankan([(string) $o['tesseract_path'], $path, 'stdout', '-l', (string) $o['lang']], 120);
    }

    private function ocrPdf(string $path): string
    {
        $o = config('studypilot.ocr');
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sp_ocr_'.bin2hex(random_bytes(6));
        if (! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Folder sementara OCR tidak dapat dibuat.');
        }
        try {
            $this->jalankan([
                (string) $o['pdftoppm_path'], '-r', '150', '-l', (string) $o['max_pdf_pages'], '-png', $path, $dir.DIRECTORY_SEPARATOR.'h',
            ], 180);
            $gambar = glob($dir.DIRECTORY_SEPARATOR.'h*.png') ?: [];
            sort($gambar, SORT_NATURAL);
            if ($gambar === []) {
                throw new RuntimeException('Halaman PDF tidak dapat dibaca.');
            }
            $teks = [];
            foreach ($gambar as $g) {
                $teks[] = $this->ocrGambar($g);
            }

            return implode("\n\n", $teks);
        } finally {
            foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
    }
}
