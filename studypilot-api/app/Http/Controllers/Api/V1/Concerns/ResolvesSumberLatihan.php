<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Materi;
use App\Models\Topik;
use App\Services\RagService;
use Illuminate\Validation\ValidationException;

/**
 * Menentukan sumber teks untuk Practice/Quiz dari materi_id ATAU topik_id.
 * Kepemilikan dicek (404 bila bukan milik user) dan materi wajib berstatus "siap" (422).
 */
trait ResolvesSumberLatihan
{
    /**
     * @return array{topik_id:?int, materi_id:?int, judul:string, teks:string}
     */
    protected function resolveSumber(int $userId, ?int $materiId, ?int $topikId): array
    {
        $maks = (int) config('studypilot.ai.max_context_chars', 12000);
        $ukuran = (int) config('studypilot.rag.chunk_size', 800);
        $tumpang = (int) config('studypilot.rag.chunk_overlap', 100);

        if ($materiId !== null) {
            $materi = Materi::milikUser($userId)->findOrFail($materiId);
            if ($materi->status_pemrosesan !== Materi::SIAP || trim((string) $materi->teks_hasil) === '') {
                throw ValidationException::withMessages([
                    'materi_id' => ['Materi belum siap. Tunggu hingga pemrosesan selesai atau proses ulang materi.'],
                ]);
            }

            return [
                'topik_id' => (int) $materi->topik_id,
                'materi_id' => (int) $materi->id,
                'judul' => (string) $materi->judul_materi,
                'teks' => RagService::sampelKonteks((string) $materi->teks_hasil, $maks, $ukuran, $tumpang),
            ];
        }

        $topik = Topik::milikUser($userId)->findOrFail((int) $topikId);
        $materi = Materi::where('topik_id', $topik->id)
            ->where('status_pemrosesan', Materi::SIAP)
            ->whereNotNull('teks_hasil')
            ->get(['id', 'judul_materi', 'teks_hasil']);

        if ($materi->isEmpty()) {
            throw ValidationException::withMessages([
                'topik_id' => ['Topik ini belum memiliki materi yang siap. Unggah materi dan tunggu pemrosesan selesai.'],
            ]);
        }

        return [
            'topik_id' => (int) $topik->id,
            'materi_id' => null,
            'judul' => (string) $topik->nama_topik,
            'teks' => RagService::sampelGabungan($materi->pluck('teks_hasil')->all(), $maks, $ukuran, $tumpang),
        ];
    }
}
