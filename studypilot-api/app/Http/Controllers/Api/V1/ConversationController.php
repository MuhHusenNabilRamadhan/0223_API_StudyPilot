<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Percakapan;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    /** Hapus satu percakapan (FR-104). Pesan ikut terhapus (CASCADE). */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = Percakapan::where('user_id', $request->user()->id)->findOrFail($id);
        $p->delete();

        return ApiResponse::ok(null, 'Percakapan berhasil dihapus.');
    }
}
