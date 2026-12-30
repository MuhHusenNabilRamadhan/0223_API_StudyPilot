<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatRequest;
use App\Http\Resources\PercakapanResource;
use App\Http\Resources\PesanResource;
use App\Models\Materi;
use App\Models\Percakapan;
use App\Models\Pesan;
use App\Services\AiProviderService;
use App\Services\RagService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContextualChatController extends Controller
{
    public function chat(ChatRequest $request, AiProviderService $ai, int $id): JsonResponse
    {
        $user = $request->user();
        $teks = $request->validated('pesan');
        $perId = $request->validated('percakapan_id');

        $materi = Materi::milikUser($user->id)->findOrFail($id);

        if (
            $materi->status_pemrosesan !== Materi::SIAP ||
            trim((string) $materi->teks_hasil) === ''
        ) {
            throw ValidationException::withMessages([
                'materi' => [
                    'Materi belum siap. Tunggu hingga pemrosesan selesai sebelum bertanya.',
                ],
            ]);
        }

        $percakapan = $perId !== null
            ? Percakapan::where('user_id', $user->id)
                ->where('materi_id', $materi->id)
                ->where('jenis_ai', Percakapan::CONTEXTUAL)
                ->findOrFail((int) $perId)
            : null;

        // Riwayat singkat untuk kesinambungan percakapan.
        $riwayat = [];

        if ($percakapan !== null) {
            $riwayat = Pesan::where('percakapan_id', $percakapan->id)
                ->orderByDesc('id')
                ->limit(6)
                ->get(['peran', 'isi'])
                ->reverse()
                ->map(static fn (Pesan $p): array => [
                    'role' => $p->peran === 'ai' ? 'assistant' : 'user',
                    'content' => RagService::potongKarakter(
                        (string) $p->isi,
                        1500
                    ),
                ])
                ->values()
                ->all();
        }

        $rag = RagService::bangunKonteks(
            $materi,
            $teks,
            (int) config('studypilot.ai.max_context_chars', 12000)
        );

        $pesanAi = array_merge(
            [[
                'role' => 'system',
                'content' => self::promptSistem(
                    $materi->judul_materi,
                    $rag['konteks']
                ),
            ]],
            $riwayat,
            [[
                'role' => 'user',
                'content' => $teks,
            ]]
        );

        // Jika AI gagal, tidak ada pesan yang disimpan.
        $jawaban = trim($ai->chat($pesanAi));

        if ($jawaban === '') {
            $jawaban = 'Maaf, saya belum dapat menyusun jawaban. Coba ajukan pertanyaan dengan kalimat lain.';
        }

        if (! $rag['ditemukan']) {
            $jawaban = RagService::catatanTidakBersumber(
                $materi->judul_materi
            )."\n\n".$jawaban;
        }

        [$percakapan, $pm, $pa] = DB::transaction(
            function () use (
                $percakapan,
                $user,
                $materi,
                $teks,
                $jawaban
            ) {
                $percakapan ??= Percakapan::create([
                    'user_id' => $user->id,
                    'materi_id' => $materi->id,
                    'jenis_ai' => Percakapan::CONTEXTUAL,
                    'judul' => Format::ringkas($teks, 60),
                ]);

                $pm = Pesan::create([
                    'percakapan_id' => $percakapan->id,
                    'peran' => 'mahasiswa',
                    'isi' => $teks,
                ]);

                $pa = Pesan::create([
                    'percakapan_id' => $percakapan->id,
                    'peran' => 'ai',
                    'isi' => $jawaban,
                ]);

                return [$percakapan, $pm, $pa];
            }
        );

        // Atribut respons sementara, bukan kolom database.
        $pm->setAttribute('bersumber_materi', null);
        $pa->setAttribute('bersumber_materi', (bool) $rag['ditemukan']);

        $percakapan->loadCount('pesan as jumlah_pesan')
            ->load('materi:id,judul_materi');

        return ApiResponse::ok([
            'percakapan' => PercakapanResource::make($percakapan)->resolve(),
            'pesan_mahasiswa' => PesanResource::make($pm)->resolve(),
            'pesan_ai' => PesanResource::make($pa)->resolve(),
            'bersumber_materi' => (bool) $rag['ditemukan'],
            'disclaimer' => config('studypilot.disclaimer'),
        ], 'Jawaban diterima.');
    }

    public function conversations(Request $request, int $id): JsonResponse
    {
        $materi = Materi::milikUser($request->user()->id)->findOrFail($id);

        $data = Percakapan::where('user_id', $request->user()->id)
            ->where('materi_id', $materi->id)
            ->where('jenis_ai', Percakapan::CONTEXTUAL)
            ->with([
                'materi:id,judul_materi',
                'pesan' => static fn ($q) => $q->orderBy('id'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return ApiResponse::ok(
            PercakapanResource::collection($data)->resolve(),
            'Percakapan materi dimuat.'
        );
    }

    public static function promptSistem(string $judul, string $konteks): string
    {
        return 'Kamu adalah asisten belajar StudyPilot untuk mahasiswa. Jawab dalam Bahasa Indonesia yang jelas dan ringkas, '
            .'BERDASARKAN materi "'.$judul.'" di bawah ini. Bila jawabannya tidak ada pada materi, katakan bahwa materi tidak membahasnya, '
            ."lalu beri penjelasan umum singkat. Jangan mengarang kutipan dari materi.\n\n=== MATERI ===\n"
            .$konteks."\n=== AKHIR MATERI ===";
    }
}
