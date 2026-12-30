<?php

namespace App\Services;

use App\Models\Materi;

/**
 * RAG sederhana tanpa vektor: teks materi dipecah menjadi potongan, lalu diperingkat dengan BM25.
 * Semua method inti statis & murni (tanpa DB/config) supaya mudah diuji.
 */
class RagService
{
    private const STOPWORD = [
        // Indonesia
        'yang', 'dan', 'di', 'ke', 'dari', 'dalam', 'untuk', 'pada', 'dengan', 'ini', 'itu', 'atau', 'adalah', 'ialah',
        'akan', 'juga', 'sudah', 'telah', 'dapat', 'bisa', 'oleh', 'karena', 'sebagai', 'saya', 'aku', 'kamu', 'anda',
        'apa', 'siapa', 'kapan', 'dimana', 'mengapa', 'kenapa', 'bagaimana', 'berapa', 'tolong', 'jelaskan', 'sebutkan',
        'ada', 'tidak', 'bukan', 'lebih', 'saja', 'para', 'agar', 'supaya', 'jika', 'maka', 'sebuah', 'suatu', 'tentang',
        'mereka', 'kita', 'kami', 'dia', 'nya', 'lah', 'kah', 'pun', 'sangat', 'seperti', 'antara', 'secara', 'bahwa',
        // Inggris
        'the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'with', 'is', 'are', 'was', 'were', 'be', 'been',
        'what', 'which', 'who', 'when', 'where', 'why', 'how', 'this', 'that', 'these', 'those', 'it', 'its', 'as', 'at',
        'by', 'from', 'can', 'do', 'does', 'did', 'not', 'please', 'explain',
    ];

    /**
     * Pecah teks menjadi potongan berukuran ~$ukuran byte dengan tumpang-tindih ~$tumpang byte.
     * Pemotongan dilakukan pada spasi (aman untuk UTF-8).
     *
     * @return array<int, string>
     */
    public static function pecahTeks(string $teks, int $ukuran, int $tumpang): array
    {
        $teks = trim((string) preg_replace('/\s+/u', ' ', $teks));
        if ($teks === '') {
            return [];
        }

        $ukuran = max(50, $ukuran);
        $tumpang = max(0, min($tumpang, intdiv($ukuran, 2)));
        $panjang = strlen($teks);
        $hasil = [];
        $mulai = 0;

        while ($mulai < $panjang) {
            $akhir = min($panjang, $mulai + $ukuran);

            if ($akhir < $panjang) {
                $jendela = substr($teks, $mulai, $akhir - $mulai);
                $spasi = strrpos($jendela, ' ');
                if ($spasi !== false && $spasi > $ukuran * 0.5) {
                    $akhir = $mulai + $spasi;
                } else {
                    $akhir = self::batasKarakter($teks, $akhir);
                    if ($akhir <= $mulai) {
                        $akhir = min($panjang, $mulai + $ukuran);
                    }
                }
            }

            $potong = trim(substr($teks, $mulai, $akhir - $mulai));
            if ($potong !== '') {
                $hasil[] = $potong;
            }
            if ($akhir >= $panjang) {
                break;
            }

            $berikut = $akhir - $tumpang;
            if ($berikut <= $mulai) {
                $berikut = $akhir;
            } else {
                // majukan ke awal kata berikutnya agar potongan tidak diawali setengah kata/karakter
                $spasi = strpos($teks, ' ', $berikut);
                $berikut = ($spasi !== false && $spasi < $akhir) ? $spasi + 1 : self::batasKarakter($teks, $berikut);
                if ($berikut <= $mulai) {
                    $berikut = $akhir;
                }
            }
            $mulai = $berikut;
        }

        return $hasil;
    }

    /** Mundurkan offset byte ke batas karakter UTF-8 terdekat. */
    private static function batasKarakter(string $s, int $offset): int
    {
        $n = strlen($s);
        while ($offset > 0 && $offset < $n && (ord($s[$offset]) & 0xC0) === 0x80) {
            $offset--;
        }

        return $offset;
    }

    /**
     * Token huruf/angka huruf-kecil tanpa stopword; akhiran ringan (-nya/-lah/-kah) dibuang.
     *
     * @return array<int, string>
     */
    public static function tokenisasi(string $teks): array
    {
        static $stop = null;
        $stop ??= array_flip(self::STOPWORD);

        if (! preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($teks), $m)) {
            return [];
        }

        $hasil = [];
        foreach ($m[0] as $t) {
            if (mb_strlen($t) > 5) {
                $t = (string) preg_replace('/(nya|lah|kah)$/u', '', $t);
            }
            if (mb_strlen($t) < 2 || isset($stop[$t])) {
                continue;
            }
            $hasil[] = $t;
        }

        return $hasil;
    }

    /**
     * Peringkat BM25 (k1=1.5, b=0.75). Hanya potongan dengan skor > 0 yang dikembalikan.
     *
     * @param  array<int, string>  $potongan
     * @return array<int, array{indeks:int, skor:float, teks:string}>
     */
    public static function peringkat(array $potongan, string $kueri, int $k): array
    {
        $potongan = array_values($potongan);
        $kata = array_values(array_unique(self::tokenisasi($kueri)));
        if ($kata === [] || $potongan === [] || $k < 1) {
            return [];
        }

        $dok = [];
        $df = [];
        $totalPanjang = 0;
        foreach ($potongan as $i => $teks) {
            $token = self::tokenisasi((string) $teks);
            $tf = array_count_values($token);
            $dok[$i] = ['tf' => $tf, 'len' => count($token)];
            $totalPanjang += count($token);
            foreach ($kata as $t) {
                if (isset($tf[$t])) {
                    $df[$t] = ($df[$t] ?? 0) + 1;
                }
            }
        }

        $n = count($potongan);
        $rata = max(1.0, $totalPanjang / $n);
        $k1 = 1.5;
        $b = 0.75;
        $hasil = [];

        foreach ($dok as $i => $d) {
            $skor = 0.0;
            foreach ($kata as $t) {
                $f = $d['tf'][$t] ?? 0;
                if ($f === 0) {
                    continue;
                }
                $idf = log(1 + ($n - $df[$t] + 0.5) / ($df[$t] + 0.5));
                $skor += $idf * ($f * ($k1 + 1)) / ($f + $k1 * (1 - $b + $b * $d['len'] / $rata));
            }
            if ($skor > 0) {
                $hasil[] = ['indeks' => $i, 'skor' => $skor, 'teks' => (string) $potongan[$i]];
            }
        }

        usort($hasil, static function (array $x, array $y): int {
            return $y['skor'] <=> $x['skor'] ?: $x['indeks'] <=> $y['indeks'];
        });

        return array_slice($hasil, 0, $k);
    }

    /**
     * Konteks untuk Contextual AI dari sebuah materi.
     *
     * @return array{konteks:string, ditemukan:bool}
     */
    public static function bangunKonteks(Materi $materi, string $kueri, int $maksKarakter): array
    {
        return self::bangunKonteksDariTeks(
            (string) $materi->teks_hasil,
            $kueri,
            (int) config('studypilot.rag.chunk_size', 800),
            (int) config('studypilot.rag.chunk_overlap', 100),
            (int) config('studypilot.rag.top_k', 4),
            $maksKarakter
        );
    }

    /**
     * Versi murni dari bangunKonteks. Bila tak ada potongan relevan, konteks berisi awal materi dan ditemukan=false.
     *
     * @return array{konteks:string, ditemukan:bool}
     */
    public static function bangunKonteksDariTeks(string $teks, string $kueri, int $ukuran, int $tumpang, int $k, int $maksKarakter): array
    {
        $potongan = self::pecahTeks($teks, $ukuran, $tumpang);
        if ($potongan === []) {
            return ['konteks' => '', 'ditemukan' => false];
        }

        $teratas = self::peringkat($potongan, $kueri, $k);
        $ditemukan = $teratas !== [];

        if ($ditemukan) {
            usort($teratas, static fn (array $x, array $y): int => $x['indeks'] <=> $y['indeks']);
            $bagian = array_map(static fn (array $p): string => '[Bagian '.($p['indeks'] + 1).'] '.$p['teks'], $teratas);
        } else {
            $bagian = [];
            foreach (array_slice($potongan, 0, max(1, $k)) as $i => $p) {
                $bagian[] = '[Bagian '.($i + 1).'] '.$p;
            }
        }

        return ['konteks' => self::potongKarakter(implode("\n\n", $bagian), $maksKarakter), 'ditemukan' => $ditemukan];
    }

    /**
     * Cuplikan berurutan dari teks (untuk membuat soal): mulai dari potongan acak, lanjut berurutan sampai batas.
     * $mulai dapat diisi (uji) agar deterministik.
     */
    public static function sampelKonteks(string $teks, int $maksKarakter, int $ukuran, int $tumpang, ?int $mulai = null): string
    {
        $potongan = self::pecahTeks($teks, $ukuran, 0);
        if ($potongan === []) {
            return '';
        }
        $n = count($potongan);
        $awal = $mulai ?? random_int(0, $n - 1);
        $awal = (($awal % $n) + $n) % $n;

        $hasil = [];
        $total = 0;
        for ($j = 0; $j < $n; $j++) {
            $p = $potongan[($awal + $j) % $n];
            if ($total + strlen($p) > $maksKarakter && $hasil !== []) {
                break;
            }
            $hasil[] = $p;
            $total += strlen($p) + 2;
        }

        return self::potongKarakter(implode("\n\n", $hasil), $maksKarakter);
    }

    /**
     * Gabungan beberapa teks materi dengan jatah karakter yang dibagi rata.
     *
     * @param  array<int, string>  $daftarTeks
     */
    public static function sampelGabungan(array $daftarTeks, int $maksKarakter, int $ukuran, int $tumpang): string
    {
        $daftarTeks = array_values(array_filter($daftarTeks, static fn ($t): bool => trim((string) $t) !== ''));
        if ($daftarTeks === []) {
            return '';
        }
        $jatah = intdiv($maksKarakter, count($daftarTeks));
        $bagian = [];
        foreach ($daftarTeks as $teks) {
            $bagian[] = self::sampelKonteks((string) $teks, $jatah, $ukuran, $tumpang);
        }

        return trim(implode("\n\n", array_filter($bagian)));
    }

    /** Potong pada batas karakter UTF-8 (tidak merusak multibyte). */
    public static function potongKarakter(string $teks, int $maks): string
    {
        if ($maks < 1 || strlen($teks) <= $maks) {
            return $teks;
        }

        return rtrim(mb_strcut($teks, 0, $maks, 'UTF-8'));
    }

    public static function catatanTidakBersumber(string $judulMateri): string
    {
        return 'Catatan: jawaban berikut tidak bersumber langsung dari materi "'.$judulMateri.'"; '
            .'bagian tersebut tidak ditemukan pada materi, sehingga ini adalah penjelasan umum yang perlu Anda periksa kembali.';
    }
}
