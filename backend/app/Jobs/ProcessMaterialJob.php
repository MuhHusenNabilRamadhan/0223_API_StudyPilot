<?php

namespace App\Jobs;

use App\Models\Materi;
use App\Services\DocumentProcessingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Memproses satu materi: menunggu -> diproses -> siap | gagal.
 * Dipanggil dengan ProcessMaterialJob::dispatch($id)->afterResponse() (QUEUE_CONNECTION=sync),
 * sehingga tidak perlu menjalankan queue worker.
 */
class ProcessMaterialJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly int $materiId)
    {
    }

    public function handle(DocumentProcessingService $layanan): void
    {
        $materi = Materi::find($this->materiId);
        if ($materi === null) {
            return;   // sudah dihapus
        }

        $materi->forceFill(['status_pemrosesan' => Materi::DIPROSES, 'catatan_pemrosesan' => null])->save();

        try {
            $teks = $layanan->ekstrak($materi);
            $materi->forceFill([
                'teks_hasil' => $teks,
                'status_pemrosesan' => Materi::SIAP,
                'catatan_pemrosesan' => null,
            ])->save();
        } catch (Throwable $e) {
            Log::warning('Pemrosesan materi gagal', ['materi_id' => $materi->id, 'galat' => $e->getMessage()]);
            $pesan = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'Terjadi kesalahan saat memproses file. Coba proses ulang.';
            $materi->forceFill([
                'teks_hasil' => null,
                'status_pemrosesan' => Materi::GAGAL,
                'catatan_pemrosesan' => mb_substr($pesan, 0, 250),
            ])->save();
        }
    }
}
