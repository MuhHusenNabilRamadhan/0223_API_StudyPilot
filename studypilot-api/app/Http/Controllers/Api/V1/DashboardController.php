<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AktivitasResource;
use App\Http\Resources\MateriResource;
use App\Http\Resources\PercakapanResource;
use App\Http\Resources\RekomendasiResource;
use App\Models\Aktivitas;
use App\Models\MataKuliah;
use App\Models\Materi;
use App\Models\Percakapan;
use App\Models\Rekomendasi;
use App\Services\AdaptiveLearningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AdaptiveLearningService $adaptif
    ) {
    }

    private function selesai(int $uid, string $jenis)
    {
        return Aktivitas::milikUser($uid)
            ->where('jenis_aktivitas', $jenis)
            ->where('status', Aktivitas::SELESAI);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $uid = $user->id;

        $rata = $this->selesai($uid, Aktivitas::QUIZ)
            ->whereNotNull('nilai')
            ->avg('nilai');

        $penguasaan = $this->adaptif->penguasaanTopikUser($uid);

        $dikuasai = count(array_filter(
            $penguasaan,
            static fn (array $p): bool =>
                $p['status_penguasaan'] === AdaptiveLearningService::STATUS_KUAT
        ));

        $progres = $penguasaan === []
            ? 0
            : (int) round(100 * $dikuasai / max(1, count($penguasaan)));

        $materiTerakhir = Materi::milikUser($uid)
            ->with('topik.mataKuliah')
            ->orderByRaw('COALESCE(last_opened_at, created_at) DESC')
            ->orderByDesc('id')
            ->first();

        $aktivitas = Aktivitas::milikUser($uid)
            ->denganHitungan()
            ->with(['topik.mataKuliah', 'materi'])
            ->orderByDesc('waktu_mulai')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $rekomendasi = Rekomendasi::where('user_id', $uid)
            ->with(['topik', 'materi'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return ApiResponse::ok([
            'user' => [
                'nama' => $user->nama,
                'program_studi' => $user->program_studi,
            ],
            'ringkasan' => [
                'rata_rata_nilai' => $rata === null
                    ? null
                    : round((float) $rata, 1),
                'total_mata_kuliah' => MataKuliah::milikUser($uid)->count(),
                'total_materi' => Materi::milikUser($uid)->count(),
                'total_materi_siap' => Materi::milikUser($uid)
                    ->where('status_pemrosesan', Materi::SIAP)
                    ->count(),
                'total_practice_selesai' => $this->selesai(
                    $uid,
                    Aktivitas::PRACTICE
                )->count(),
                'total_quiz_selesai' => $this->selesai(
                    $uid,
                    Aktivitas::QUIZ
                )->count(),
                'progres_persen' => $progres,
            ],
            'materi_terakhir' => $materiTerakhir
                ? MateriResource::make($materiTerakhir)->resolve()
                : null,
            'aktivitas_terakhir' => AktivitasResource::collection(
                $aktivitas
            )->resolve(),
            'penguasaan_topik' => $penguasaan,
            'rekomendasi' => RekomendasiResource::collection(
                $rekomendasi
            )->resolve(),
        ], 'Dashboard dimuat.');
    }

    public function recommendations(Request $request): JsonResponse
    {
        $data = Rekomendasi::where('user_id', $request->user()->id)
            ->with(['topik', 'materi'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return ApiResponse::ok(
            RekomendasiResource::collection($data)->resolve(),
            'Rekomendasi dimuat.'
        );
    }

    public function progress(Request $request): JsonResponse
    {
        $uid = $request->user()->id;

        $rata = $this->selesai($uid, Aktivitas::QUIZ)
            ->whereNotNull('nilai')
            ->avg('nilai');

        $tren = $this->selesai($uid, Aktivitas::QUIZ)
            ->whereNotNull('nilai')
            ->whereNotNull('waktu_selesai')
            ->orderByDesc('waktu_selesai')
            ->orderByDesc('id')
            ->limit(20)
            ->get(['waktu_selesai', 'nilai'])
            ->reverse()
            ->values()
            ->map(static fn (Aktivitas $a): array => [
                'tanggal' => $a->waktu_selesai->format('Y-m-d'),
                'nilai' => (float) $a->nilai,
            ])
            ->all();

        return ApiResponse::ok([
            'rata_rata_nilai' => $rata === null
                ? null
                : round((float) $rata, 1),
            'penguasaan_topik' => $this->adaptif->penguasaanTopikUser($uid),
            'tren' => $tren,
        ], 'Perkembangan belajar dimuat.');
    }

    public function history(Request $request): JsonResponse
    {
        $uid = $request->user()->id;

        $aktivitas = Aktivitas::milikUser($uid)
            ->denganHitungan()
            ->with(['topik.mataKuliah', 'materi'])
            ->orderByDesc('waktu_mulai')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $percakapan = Percakapan::where('user_id', $uid)
            ->withCount('pesan as jumlah_pesan')
            ->with([
                'materi:id,judul_materi',
                'pesan' => function ($query) {
                    $query->orderBy('created_at')
                        ->orderBy('id');
                },
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return ApiResponse::ok([
            'aktivitas' => AktivitasResource::collection(
                $aktivitas
            )->resolve(),
            'percakapan' => PercakapanResource::collection(
                $percakapan
            )->resolve(),
        ], 'Riwayat belajar dimuat.');
    }
}