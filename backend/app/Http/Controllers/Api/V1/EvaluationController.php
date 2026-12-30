<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AktivitasResource;
use App\Http\Resources\RekomendasiResource;
use App\Models\Aktivitas;
use App\Models\Rekomendasi;
use App\Services\AdaptiveLearningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EvaluationController extends Controller
{
    public function show(Request $request, AdaptiveLearningService $adaptif, int $id): JsonResponse
    {
        $uid = $request->user()->id;
        $a = Aktivitas::milikUser($uid)->denganHitungan()->with(['topik.mataKuliah', 'materi', 'soal.jawaban'])->findOrFail($id);

        if ($a->status !== Aktivitas::SELESAI) {
            throw ValidationException::withMessages(['aktivitas' => ['Evaluasi tersedia setelah aktivitas selesai.']]);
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
            $rekomendasi = Rekomendasi::where('user_id', $uid)->where('topik_id', $a->topik_id)->with(['topik', 'materi'])
                ->orderByDesc('created_at')->orderByDesc('id')->get();
        }

        return ApiResponse::ok([
            'aktivitas' => AktivitasResource::make($a)->resolve(),
            'analisis' => (string) ($a->analisis ?? ''),
            'penguasaan_topik' => $penguasaan,
            'rekomendasi' => RekomendasiResource::collection($rekomendasi)->resolve(),
        ], 'Evaluasi dimuat.');
    }
}
