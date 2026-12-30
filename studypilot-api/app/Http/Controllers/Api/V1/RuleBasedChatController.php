<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatRequest;
use App\Http\Resources\PercakapanResource;
use App\Http\Resources\PesanResource;
use App\Models\Percakapan;
use App\Models\Pesan;
use App\Services\RuleEngineService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RuleBasedChatController extends Controller
{
    public function chat(ChatRequest $request, RuleEngineService $mesin): JsonResponse
    {
        $user = $request->user();
        $teks = $request->validated('pesan');
        $perId = $request->validated('percakapan_id');

        $percakapan = $perId !== null
            ? Percakapan::where('user_id', $user->id)
                ->where('jenis_ai', Percakapan::RULE_BASED)
                ->findOrFail((int) $perId)
            : null;

        $jawaban = $mesin->jawab($user, $teks);

        [$percakapan, $pesanMhs, $pesanAi] = DB::transaction(
            function () use ($percakapan, $user, $teks, $jawaban) {
                $percakapan ??= Percakapan::create([
                    'user_id' => $user->id,
                    'materi_id' => null,
                    'jenis_ai' => Percakapan::RULE_BASED,
                    'judul' => Format::ringkas($teks, 60),
                ]);

                $mhs = Pesan::create([
                    'percakapan_id' => $percakapan->id,
                    'peran' => 'mahasiswa',
                    'isi' => $teks,
                ]);

                $ai = Pesan::create([
                    'percakapan_id' => $percakapan->id,
                    'peran' => 'ai',
                    'isi' => $jawaban,
                ]);

                return [$percakapan, $mhs, $ai];
            }
        );

        // Atribut respons sementara, bukan kolom database.
        $pesanMhs->setAttribute('bersumber_materi', null);
        $pesanAi->setAttribute('bersumber_materi', null);

        $percakapan->loadCount('pesan as jumlah_pesan');

        return ApiResponse::ok([
            'percakapan' => PercakapanResource::make($percakapan)->resolve(),
            'pesan_mahasiswa' => PesanResource::make($pesanMhs)->resolve(),
            'pesan_ai' => PesanResource::make($pesanAi)->resolve(),
            'bersumber_materi' => false,
            'disclaimer' => config('studypilot.disclaimer'),
        ], 'Pesan terkirim.');
    }

    public function index(Request $request): JsonResponse
    {
        $data = Percakapan::where('user_id', $request->user()->id)
            ->where('jenis_ai', Percakapan::RULE_BASED)
            ->withCount('pesan as jumlah_pesan')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return ApiResponse::ok(
            PercakapanResource::collection($data)->resolve(),
            'Riwayat percakapan dimuat.'
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $p = Percakapan::where('user_id', $request->user()->id)
            ->where('jenis_ai', Percakapan::RULE_BASED)
            ->with([
                'pesan' => static fn ($q) => $q->orderBy('id'),
            ])
            ->findOrFail($id);

        return ApiResponse::ok(
            PercakapanResource::make($p)->resolve(),
            'Percakapan dimuat.'
        );
    }
}
