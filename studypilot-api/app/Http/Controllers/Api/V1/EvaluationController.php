<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AktivitasResource;
use App\Http\Resources\RekomendasiResource;
use App\Models\Aktivitas;
use App\Models\Jawaban;
use App\Models\Rekomendasi;
use App\Models\Soal;
use App\Services\AdaptiveLearningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EvaluationController extends Controller
{
    /**
     * Membentuk analisis berdasarkan data aktivitas yang sudah tersedia.
     * Hasil hanya menjadi atribut sementara, bukan kolom database.
     */
    private function buatAnalisis(
        Aktivitas $aktivitas,
        AdaptiveLearningService $adaptif,
        int $userId
    ): string {
        if ($aktivitas->jenis_aktivitas === Aktivitas::PRACTICE) {
            $soalIds = Soal::where(
                'aktivitas_id',
                $aktivitas->id
            )->select('id');

            $total = Soal::where(
                'aktivitas_id',
                $aktivitas->id
            )->count();

            $benar = Jawaban::whereIn('soal_id', $soalIds)
                ->where('benar', true)
                ->count();

            return "Anda menjawab benar {$benar} dari {$total} soal Practice dengan nilai ".
                round((float) $aktivitas->nilai, 1).'.';
        }

        if ($aktivitas->jenis_aktivitas === Aktivitas::QUIZ) {
            $aktivitas->loadMissing([
                'topik',
                'soal.jawaban',
            ]);

            $daftarSoal = $aktivitas->soal;
            $jumlah = $daftarSoal->count();

            $benar = $daftarSoal->filter(
                static fn ($soal): bool => (bool) $soal->jawaban?->benar
            )->count();

            $penguasaan = null;

            if ($aktivitas->topik_id !== null) {
                foreach (
                    $adaptif->penguasaanTopikUser($userId) as $item
                ) {
                    if (
                        $item['topik_id'] === (int) $aktivitas->topik_id
                    ) {
                        $penguasaan = $item['tingkat_penguasaan'];
                        break;
                    }
                }
            }

            $levelBerikut = AdaptiveLearningService::levelBerikutnya(
                $aktivitas->tingkat_kesulitan,
                $aktivitas->nilai === null
                    ? null
                    : (float) $aktivitas->nilai
            );

            return AdaptiveLearningService::susunAnalisis(
                (float) $aktivitas->nilai,
                $benar,
                $jumlah,
                $penguasaan,
                $levelBerikut,
                (string) ($aktivitas->topik?->nama_topik ?? 'ini')
            );
        }

        return 'Analisis aktivitas belum tersedia.';
    }

    public function show(
        Request $request,
        AdaptiveLearningService $adaptif,
        int $id
    ): JsonResponse {
        $uid = $request->user()->id;

        $a = Aktivitas::milikUser($uid)
            ->denganHitungan()
            ->with([
                'topik.mataKuliah',
                'materi',
                'soal.jawaban',
            ])
            ->findOrFail($id);

        if ($a->status !== Aktivitas::SELESAI) {
            throw ValidationException::withMessages([
                'aktivitas' => [
                    'Evaluasi tersedia setelah aktivitas selesai.',
                ],
            ]);
        }

        $penguasaan = null;
        $rekomendasi = collect();

        if ($a->topik_id !== null) {
            foreach ($adaptif->penguasaanTopikUser($uid) as $p) {
                if ($p['topik_id'] === (int) $a->topik_id) {
                    $penguasaan = $p;
                    break;
                }
            }

            $rekomendasi = Rekomendasi::where('user_id', $uid)
                ->where('topik_id', $a->topik_id)
                ->with(['topik', 'materi'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();
        }

        $analisis = $this->buatAnalisis(
            $a,
            $adaptif,
            (int) $uid
        );

        // Atribut sementara untuk AktivitasResource.
        $a->setAttribute('analisis', $analisis);

        $totalSoal = $a->soal->count();
        $jumlahBenar = $a->soal->filter(
            static fn ($soal): bool => (bool) $soal->jawaban?->benar
        )->count();
        $jumlahSalah = max(0, $totalSoal - $jumlahBenar);
        $nilaiAkhir = (int) round((float) $a->nilai);
        $persenPenguasaan = $penguasaan !== null
            ? (float) ($penguasaan['tingkat_penguasaan'] ?? $nilaiAkhir)
            : (float) $nilaiAkhir;
        $kategoriPenguasaan = $penguasaan['kategori']
            ?? ($nilaiAkhir >= 80 ? 'Menguasai' : ($nilaiAkhir >= 60 ? 'Cukup Menguasai' : 'Belum Menguasai'));

        return ApiResponse::ok([
            // Field flat yang langsung dibaca EvaluationDto Android
            'id' => $a->id,
            'quiz_id' => $a->id,
            'material_id' => $a->materi_id,
            'topic_id' => $a->topik_id,
            'title' => $a->materi?->judul_materi ?? $a->topik?->nama_topik ?? 'Hasil Evaluasi',
            'topic_title' => $a->topik?->nama_topik,
            'score' => $nilaiAkhir,
            'max_score' => 100,
            'correct_count' => $jumlahBenar,
            'wrong_count' => $jumlahSalah,
            'total_questions' => $totalSoal,
            'mastery_percentage' => $persenPenguasaan,
            'mastery_category' => $kategoriPenguasaan,
            'difficulty' => (string) $a->tingkat_kesulitan,
            'ability_analysis' => $analisis,

            // Field asli Laravel tetap dipertahankan
            'aktivitas' => AktivitasResource::make($a)->resolve(),
            'analisis' => $analisis,
            'penguasaan_topik' => $penguasaan,
            'rekomendasi' => RekomendasiResource::collection(
                $rekomendasi
            )->resolve(),
        ], 'Evaluasi dimuat.');
    }
}