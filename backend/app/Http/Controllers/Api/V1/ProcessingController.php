<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MateriResource;
use App\Jobs\ProcessMaterialJob;
use App\Models\Materi;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcessingController extends Controller
{
    public function status(Request $request, int $id): JsonResponse
    {
        $m = Materi::milikUser($request->user()->id)->findOrFail($id);

        return ApiResponse::ok([
            'id' => (int) $m->id,
            'status_pemrosesan' => $m->status_pemrosesan,
            'catatan_pemrosesan' => $m->catatan_pemrosesan,
        ], 'Status pemrosesan dimuat.');
    }

    /** Mulai ulang pemrosesan (mis. setelah gagal). Tidak berjalan ganda bila sedang diproses. */
    public function process(Request $request, int $id): JsonResponse
    {
        $m = Materi::milikUser($request->user()->id)->with('topik.mataKuliah')->findOrFail($id);

        if ($m->status_pemrosesan !== Materi::DIPROSES) {
            $m->forceFill(['status_pemrosesan' => Materi::MENUNGGU, 'catatan_pemrosesan' => null])->save();
            ProcessMaterialJob::dispatch($m->id)->afterResponse();
        }

        return ApiResponse::ok(MateriResource::make($m->fresh(['topik.mataKuliah']))->resolve(), 'Pemrosesan dimulai.', 202);
    }
}
