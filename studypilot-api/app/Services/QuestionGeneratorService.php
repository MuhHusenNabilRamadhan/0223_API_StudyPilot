<?php

namespace App\Services;

use App\Exceptions\AiUnavailableException;

/**
 * Membuat soal pilihan ganda (4 opsi) dari teks materi lewat Provider AI.
 * Urutan opsi diacak di server dan kunci dipetakan ulang.
 */
class QuestionGeneratorService
{
    public const HURUF = ['A', 'B', 'C', 'D'];

    public function __construct(private readonly AiProviderService $ai)
    {
    }

    /**
     * @return array<int, array{teks_soal:string,opsi_jawaban:array<int,string>,kunci_jawaban:string,pembahasan:string,tingkat_kesulitan:?string}>
     *
     * @throws AiUnavailableException
     */
    public function buat(string $konteks, int $jumlah, ?string $tingkat, string $judul): array
    {
        $jumlah = max(1, $jumlah);
        $pesan = self::susunPesan($konteks, $jumlah, $tingkat, $judul);

        $terbaik = [];
        $dilihat = [];

        for ($percobaan = 0; $percobaan < 2; $percobaan++) {
            try {
                $json = $this->ai->chatJson($pesan);
            } catch (AiUnavailableException $e) {
                if ($percobaan === 1 && $terbaik === []) {
                    throw $e;
                }

                continue;
            }

            $soal = self::validasi($json, $tingkat);

            // Gabungkan hasil percobaan dan buang soal duplikat.
            foreach ($soal as $item) {
                $kunci = mb_strtolower(trim($item['teks_soal']));

                if (isset($dilihat[$kunci])) {
                    continue;
                }

                $dilihat[$kunci] = true;
                $terbaik[] = $item;

                if (count($terbaik) >= $jumlah) {
                    break;
                }
            }

            if (count($terbaik) >= $jumlah) {
                break;
            }
        }

        // Quiz tidak boleh dibuat dengan jumlah soal kurang dari permintaan.
        if (count($terbaik) !== $jumlah) {
            throw new AiUnavailableException(
                "Belum berhasil membuat tepat $jumlah soal valid dari materi ini. Silakan coba lagi."
            );
        }

        return array_map(
            [self::class, 'acakOpsi'],
            array_slice($terbaik, 0, $jumlah)
        );
    }

    /** @return array<int, array{role:string,content:string}> */
    public static function susunPesan(string $konteks, int $jumlah, ?string $tingkat, string $judul): array
    {
        $level = $tingkat !== null
            ? "Tingkat kesulitan: $tingkat."
            : 'Variasikan tingkat kesulitan dari mudah hingga sedang.';

        $sistem = 'Kamu adalah pembuat soal untuk mahasiswa. Buat soal HANYA berdasarkan teks materi yang diberikan. '
            .'Jangan mengarang fakta di luar materi. Gunakan Bahasa Indonesia. Balas HANYA dengan JSON valid tanpa teks lain.';

        $pengguna = "Judul materi: $judul\n$level\n"
            ."Buat tepat $jumlah soal pilihan ganda, masing-masing dengan 4 opsi yang masuk akal dan hanya satu yang benar.\n"
            .'Format JSON: {"soal":[{"pertanyaan":"...","opsi":["...","...","...","..."],"jawaban_benar":"A","pembahasan":"..."}]}'."\n"
            ."jawaban_benar berisi huruf A, B, C, atau D yang sesuai urutan opsi.\n\n"
            ."=== MATERI ===\n$konteks\n=== AKHIR MATERI ===";

        return [
            ['role' => 'system', 'content' => $sistem],
            ['role' => 'user', 'content' => $pengguna],
        ];
    }

    /**
     * Validasi ketat keluaran AI. Soal yang cacat dibuang.
     *
     * @param array<mixed> $json
     * @return array<int, array{teks_soal:string,opsi_jawaban:array<int,string>,kunci_jawaban:string,pembahasan:string,tingkat_kesulitan:?string}>
     */
    public static function validasi(array $json, ?string $tingkat): array
    {
        $daftar = $json['soal'] ?? $json['questions'] ?? (array_is_list($json) ? $json : []);

        if (! is_array($daftar)) {
            return [];
        }

        $hasil = [];
        $dilihat = [];

        foreach ($daftar as $s) {
            if (! is_array($s)) {
                continue;
            }

            $tanya = trim((string) ($s['pertanyaan'] ?? $s['teks_soal'] ?? $s['question'] ?? ''));
            $opsi = $s['opsi'] ?? $s['opsi_jawaban'] ?? $s['options'] ?? null;

            if ($tanya === '' || ! is_array($opsi)) {
                continue;
            }

            $opsi = array_values(array_map(
                static fn ($o) => trim(
                    self::buangAwalanHuruf((string) (is_scalar($o) ? $o : ''))
                ),
                $opsi
            ));

            if (
                count($opsi) !== 4
                || in_array('', $opsi, true)
                || count(array_unique(array_map('mb_strtolower', $opsi))) !== 4
            ) {
                continue;
            }

            $idx = self::indeksKunci(
                $s['jawaban_benar'] ?? $s['kunci_jawaban'] ?? $s['answer'] ?? null,
                $opsi
            );

            if ($idx === null) {
                continue;
            }

            $kunciTeks = mb_strtolower($tanya);

            if (isset($dilihat[$kunciTeks])) {
                continue;
            }

            $dilihat[$kunciTeks] = true;

            $pembahasan = trim((string) ($s['pembahasan'] ?? $s['explanation'] ?? ''));

            $hasil[] = [
                'teks_soal' => mb_substr($tanya, 0, 2000),
                'opsi_jawaban' => array_map(
                    static fn (string $o) => mb_substr($o, 0, 500),
                    $opsi
                ),
                'kunci_jawaban' => self::HURUF[$idx],
                'pembahasan' => mb_substr($pembahasan, 0, 2000),
                'tingkat_kesulitan' => $tingkat,
            ];
        }

        return $hasil;
    }

    /** Buang awalan "A. ", "B) " dari teks opsi. */
    public static function buangAwalanHuruf(string $opsi): string
    {
        return preg_replace('/^\s*[A-Da-d][\.\)\:]\s+/u', '', $opsi) ?? $opsi;
    }

    /**
     * Ubah kunci dari AI menjadi indeks opsi.
     *
     * @param array<int, string> $opsi
     */
    public static function indeksKunci(mixed $kunci, array $opsi): ?int
    {
        if (is_int($kunci)) {
            return $kunci >= 0 && $kunci < count($opsi) ? $kunci : null;
        }

        if (! is_string($kunci)) {
            return null;
        }

        $k = trim($kunci);

        if ($k === '') {
            return null;
        }

        if (preg_match('/^([A-Da-d])(?:[\.\)\:]\s.*|[\.\)\:])?$/su', $k, $m) === 1) {
            return ord(strtoupper($m[1])) - ord('A');
        }

        foreach ($opsi as $i => $teks) {
            if (mb_strtolower(trim((string) $teks)) === mb_strtolower($k)) {
                return (int) $i;
            }
        }

        return null;
    }

    /**
     * Acak opsi dan petakan ulang kunci.
     *
     * @param array{teks_soal:string,opsi_jawaban:array<int,string>,kunci_jawaban:string,pembahasan:string,tingkat_kesulitan:?string} $soal
     */
    public static function acakOpsi(array $soal, ?callable $pengacak = null): array
    {
        $pengacak ??= static function (array $item): array {
            for ($i = count($item) - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$item[$i], $item[$j]] = [$item[$j], $item[$i]];
            }

            return $item;
        };

        $indeksBenar = array_search($soal['kunci_jawaban'], self::HURUF, true);
        $item = [];

        foreach (array_values($soal['opsi_jawaban']) as $i => $teks) {
            $item[] = [
                'teks' => $teks,
                'benar' => $i === $indeksBenar,
            ];
        }

        $item = array_values($pengacak($item));
        $soal['opsi_jawaban'] = array_column($item, 'teks');

        foreach ($item as $i => $it) {
            if ($it['benar']) {
                $soal['kunci_jawaban'] = self::HURUF[$i];
            }
        }

        return $soal;
    }
}
