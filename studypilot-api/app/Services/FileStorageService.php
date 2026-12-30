<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Penyimpanan file materi di disk PRIVAT: storage/app/private/materials/{user_id}/{uuid}.{ext}
 * (Laravel 11+: disk 'local' mengarah ke storage/app/private). Tidak ada URL publik.
 */
class FileStorageService
{
    /** Nama file aman untuk ditampilkan: tanpa path, tanpa karakter kontrol, maks 150. */
    public static function bersihkanNama(string $nama): string
    {
        $nama = str_replace(["\0", '/', '\\'], '', $nama);
        $nama = preg_replace('/[\x00-\x1F\x7F]+/u', '', $nama) ?? '';
        $nama = trim($nama);
        if ($nama === '') {
            $nama = 'materi';
        }
        if (mb_strlen($nama) > 150) {
            $ext = pathinfo($nama, PATHINFO_EXTENSION);
            $dasar = mb_substr(pathinfo($nama, PATHINFO_FILENAME), 0, 140 - mb_strlen($ext));
            $nama = $dasar.($ext !== '' ? '.'.$ext : '');
        }

        return $nama;
    }

    /** UUID v4 (acak, tanpa dependensi framework). */
    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $h = bin2hex($b);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-'.substr($h, 12, 4).'-'.substr($h, 16, 4).'-'.substr($h, 20, 12);
    }

    /** Lokasi relatif unik. */
    public static function bangunLokasi(int $userId, string $ext): string
    {
        return trim((string) config('studypilot.upload.path'), '/').'/'.$userId.'/'.self::uuid().'.'.strtolower($ext);
    }

    private function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk((string) config('studypilot.upload.disk'));
    }

    /** @return array{lokasi:string,nama_file:string,format_file:string,ukuran_file:int} */
    public function simpanUnggahan(UploadedFile $file, int $userId): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        $lokasi = self::bangunLokasi($userId, $ext);
        $ukuran = (int) $file->getSize();
        $nama = self::bersihkanNama($file->getClientOriginalName());

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new \RuntimeException('File tidak dapat dibaca.');
        }
        try {
            $ok = $this->disk()->put($lokasi, $stream);
        } finally {
            fclose($stream);
        }
        if (! $ok) {
            throw new \RuntimeException('File gagal disimpan.');
        }

        return ['lokasi' => $lokasi, 'nama_file' => $nama, 'format_file' => $ext, 'ukuran_file' => $ukuran];
    }

    /** Materi teks langsung disimpan sebagai .txt. */
    public function simpanTeks(string $teks, string $judul, int $userId): array
    {
        $lokasi = self::bangunLokasi($userId, 'txt');
        if (! $this->disk()->put($lokasi, $teks)) {
            throw new \RuntimeException('File gagal disimpan.');
        }

        return [
            'lokasi' => $lokasi,
            'nama_file' => self::bersihkanNama($judul).'.txt',
            'format_file' => 'txt',
            'ukuran_file' => strlen($teks),
        ];
    }

    public function hapus(?string $lokasi): void
    {
        if ($lokasi !== null && $lokasi !== '' && $this->disk()->exists($lokasi)) {
            $this->disk()->delete($lokasi);
        }
    }

    public function ada(?string $lokasi): bool
    {
        return $lokasi !== null && $lokasi !== '' && $this->disk()->exists($lokasi);
    }

    /** Path absolut di server (untuk pemrosesan dokumen & unduh). */
    public function pathAbsolut(string $lokasi): string
    {
        return $this->disk()->path($lokasi);
    }
}
