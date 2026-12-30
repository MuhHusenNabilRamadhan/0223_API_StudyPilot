<?php

namespace App\Services;

use App\Models\Aktivitas;
use App\Models\Rekomendasi;
use Illuminate\Support\Facades\DB;

/**
 * Adaptive Learning (ISS-010).
 * - Penguasaan topik = rata-rata maksimal N nilai Quiz selesai terbaru.
 * - Level Quiz berikutnya:
 *   tanpa riwayat -> mudah;
 *   nilai terakhir >= ambang -> naik satu level;
 *   selain itu -> tetap (tidak turun).
 *
 * Analisis hanya dibuat sebagai atribut respons,
 * tidak disimpan ke kolom database.
 */
class AdaptiveLearningService
{
    public const LEVEL = ['mudah', 'sedang', 'sulit'];

    public const STATUS_KUAT = 'dikuasai';

    public const STATUS_CUKUP = 'cukup';

    public const STATUS_LEMAH = 'perlu_perhatian';

    // ------------------------------------------------------------------
    // Logika murni
    // ------------------------------------------------------------------

    /**
     * @param array<int, float|int|string|null> $nilaiLamaKeBaru
     *        Urut lama ke terbaru; dipakai N nilai terakhir.
     */
    public static function hitungPenguasaan(
        array $nilaiLamaKeBaru,
        ?int $n = null
    ): ?float {
        $n ??= (int) config('studypilot.adaptive.last_n', 3);

        $nilai = [];

        foreach ($nilaiLamaKeBaru as $v) {
            if ($v !== null && $v !== '' && is_numeric($v)) {
                $nilai[] = (float) $v;
            }
        }

        $nilai = array_slice($nilai, -max(1, $n));

        if ($nilai === []) {
            return null;
        }

        return round(array_sum($nilai) / count($nilai), 2);
    }

    public static function statusPenguasaan(
        ?float $penguasaan,
        ?float $kuat = null,
        ?float $lemah = null
    ): ?string {
        if ($penguasaan === null) {
            return null;
        }

        $kuat ??= (float) config(
            'studypilot.adaptive.strong_from',
            75
        );

        // SRS: 0-49 belum menguasai, 50-74 cukup, 75-100 menguasai.
        $lemah ??= (float) config(
            'studypilot.adaptive.weak_below',
            50
        );

        if ($penguasaan >= $kuat) {
            return self::STATUS_KUAT;
        }

        return $penguasaan >= $lemah
            ? self::STATUS_CUKUP
            : self::STATUS_LEMAH;
    }

    public static function levelBerikutnya(
        ?string $levelTerakhir,
        ?float $nilaiTerakhir,
        ?float $ambang = null
    ): string {
        $ambang ??= (float) config(
            'studypilot.adaptive.promote_threshold',
            75
        );

        $idx = array_search(
            $levelTerakhir,
            self::LEVEL,
            true
        );

        if ($idx === false || $nilaiTerakhir === null) {
            return self::LEVEL[0];
        }

        if ($nilaiTerakhir >= $ambang) {
            $idx = min(
                $idx + 1,
                count(self::LEVEL) - 1
            );
        }

        return self::LEVEL[$idx];
    }

    public static function isiRekomendasi(
        string $topik,
        float $penguasaan,
        string $levelBerikut,
        ?string $materi = null
    ): string {
        $lemah = (float) config(
            'studypilot.adaptive.weak_below',
            50
        );

        $kuat = (float) config(
            'studypilot.adaptive.strong_from',
            75
        );

        $nama = $materi !== null && $materi !== ''
            ? $materi
            : $topik;

        $skor = rtrim(
            rtrim(
                number_format($penguasaan, 1, '.', ''),
                '0'
            ),
            '.'
        );

        if ($penguasaan < $lemah) {
            return "Penguasaan topik \"$topik\" masih $skor. Ulangi materi \"$nama\" lalu coba Practice sebelum Quiz berikutnya.";
        }

        if ($penguasaan < $kuat) {
            return "Penguasaan topik \"$topik\" cukup ($skor). Lakukan latihan Practice tambahan pada \"$topik\" agar lebih mantap.";
        }

        return "Penguasaan topik \"$topik\" sudah baik ($skor). Lanjut ke tingkat $levelBerikut untuk \"$topik\".";
    }

    /**
     * Membentuk analisis singkat satu Quiz.
     * Analisis tidak disimpan sebagai kolom database.
     */
    public static function susunAnalisis(
        float $nilai,
        int $benar,
        int $jumlah,
        ?float $penguasaan,
        string $levelBerikut,
        string $topik
    ): string {
        $kesimpulan = match (
            self::statusPenguasaan($penguasaan ?? $nilai)
        ) {
            self::STATUS_KUAT =>
                'Pemahamanmu pada topik ini sudah kuat.',

            self::STATUS_CUKUP =>
                'Pemahamanmu cukup, masih ada bagian yang perlu diperkuat.',

            default =>
                'Masih ada bagian penting yang perlu dipelajari ulang.',
        };

        $teks = "Kamu menjawab $benar dari $jumlah soal dengan benar pada topik \"$topik\" (nilai "
            . round($nilai, 1)
            . '). ';

        if ($penguasaan !== null) {
            $teks .= 'Penguasaan topik saat ini '
                . round($penguasaan, 1)
                . '. ';
        }

        return $teks
            . $kesimpulan
            . " Quiz berikutnya disarankan pada tingkat $levelBerikut.";
    }

    // ------------------------------------------------------------------
    // Logika berbasis database
    // ------------------------------------------------------------------

    /**
     * Penguasaan per topik milik user.
     * Hanya topik yang memiliki Quiz selesai yang ditampilkan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function penguasaanTopikUser(int $userId): array
    {
        $quiz = Aktivitas::milikUser($userId)
            ->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->where('status', Aktivitas::SELESAI)
            ->whereNotNull('topik_id')
            ->whereNotNull('nilai')
            ->with('topik.mataKuliah')
            ->orderBy('waktu_selesai')
            ->orderBy('id')
            ->get([
                'id',
                'topik_id',
                'tingkat_kesulitan',
                'nilai',
                'waktu_selesai',
            ]);

        $hasil = [];

        foreach ($quiz->groupBy('topik_id') as $topikId => $daftar) {
            $terbaru = $daftar->last();
            $topik = $terbaru->topik;

            if ($topik === null) {
                continue;
            }

            $penguasaan = self::hitungPenguasaan(
                $daftar->pluck('nilai')->all()
            );

            $hasil[] = [
                'topik_id' => (int) $topikId,
                'topik_nama' => $topik->nama_topik,
                'mata_kuliah_nama' => $topik->mataKuliah?->nama_mk,
                'tingkat_penguasaan' => $penguasaan,
                'status_penguasaan' => self::statusPenguasaan(
                    $penguasaan
                ),
                'tingkat_kesulitan_berikutnya' => self::levelBerikutnya(
                    $terbaru->tingkat_kesulitan,
                    (float) $terbaru->nilai
                ),
                'jumlah_quiz' => $daftar->count(),
            ];
        }

        // Topik yang paling membutuhkan perhatian ditampilkan dahulu.
        usort(
            $hasil,
            static fn (array $a, array $b): int =>
                $a['tingkat_penguasaan']
                <=> $b['tingkat_penguasaan']
        );

        return $hasil;
    }

    /**
     * Menentukan level untuk Quiz baru pada topik tertentu.
     * Topik null atau tanpa riwayat menggunakan level default.
     */
    public function levelUntukQuiz(
        int $userId,
        ?int $topikId
    ): string {
        if ($topikId === null) {
            return (string) config(
                'studypilot.quiz.default_level',
                'mudah'
            );
        }

        $terakhir = Aktivitas::milikUser($userId)
            ->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->where('status', Aktivitas::SELESAI)
            ->where('topik_id', $topikId)
            ->whereNotNull('nilai')
            ->orderByDesc('waktu_selesai')
            ->orderByDesc('id')
            ->first([
                'tingkat_kesulitan',
                'nilai',
            ]);

        return self::levelBerikutnya(
            $terakhir?->tingkat_kesulitan,
            $terakhir?->nilai === null
                ? null
                : (float) $terakhir->nilai
        );
    }

    /**
     * Dipanggil setelah Quiz selesai.
     * Mengganti rekomendasi lama user dan topik dengan rekomendasi baru.
     *
     * @return array{penguasaan:?float,level_berikut:string}
     */
    public function perbaruiSetelahSelesai(
        Aktivitas $aktivitas
    ): array {
        $berikut = self::levelBerikutnya(
            $aktivitas->tingkat_kesulitan,
            $aktivitas->nilai === null
                ? null
                : (float) $aktivitas->nilai
        );

        if (
            $aktivitas->topik_id === null
            || $aktivitas->nilai === null
        ) {
            return [
                'penguasaan' => null,
                'level_berikut' => $berikut,
            ];
        }

        $aktivitas->loadMissing('topik', 'materi');

        $nilai = Aktivitas::milikUser($aktivitas->user_id)
            ->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->where('status', Aktivitas::SELESAI)
            ->where('topik_id', $aktivitas->topik_id)
            ->whereNotNull('nilai')
            ->orderBy('waktu_selesai')
            ->orderBy('id')
            ->pluck('nilai')
            ->all();

        $penguasaan = self::hitungPenguasaan($nilai);

        if ($penguasaan === null) {
            return [
                'penguasaan' => null,
                'level_berikut' => $berikut,
            ];
        }

        DB::transaction(function () use (
            $aktivitas,
            $penguasaan,
            $berikut
        ): void {
            Rekomendasi::where('user_id', $aktivitas->user_id)
                ->where('topik_id', $aktivitas->topik_id)
                ->delete();

            Rekomendasi::create([
                'user_id' => $aktivitas->user_id,
                'topik_id' => $aktivitas->topik_id,
                'materi_id' => $aktivitas->materi_id,
                'isi_rekomendasi' => self::isiRekomendasi(
                    (string) $aktivitas->topik?->nama_topik,
                    $penguasaan,
                    $berikut,
                    $aktivitas->materi?->judul_materi
                ),
                'tingkat_kesulitan_saran' => $berikut,
                'tingkat_penguasaan' => $penguasaan,
            ]);
        });

        return [
            'penguasaan' => $penguasaan,
            'level_berikut' => $berikut,
        ];
    }
}
