<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesSumberLatihan;
use App\Http\Controllers\Controller;
use App\Http\Requests\GeneratePracticeRequest;
use App\Http\Requests\SubmitAnswerRequest;
use App\Http\Resources\AktivitasResource;
use App\Http\Resources\SoalResource;
use App\Models\Aktivitas;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Services\QuestionGeneratorService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PracticeController extends Controller
{
    use ResolvesSumberLatihan;

    private function muat(int $userId, int $id, bool $denganSoal): Aktivitas
    {
        $with = ['topik.mataKuliah', 'materi'];
        if ($denganSoal) {
            $with[] = 'soal.jawaban';
        }

        return Aktivitas::milikUser($userId)->where('jenis_aktivitas', Aktivitas::PRACTICE)
            ->denganHitungan()->with($with)->findOrFail($id);
    }

    public function generate(GeneratePracticeRequest $request, QuestionGeneratorService $pembuat): JsonResponse
    {
        $user = $request->user();
        $jumlah = (int) ($request->validated('jumlah') ?? config('studypilot.practice.default_count', 5));

        $sumber = $this->resolveSumber(
            $user->id,
            $request->filled('materi_id') ? (int) $request->validated('materi_id') : null,
            $request->filled('topik_id') ? (int) $request->validated('topik_id') : null
        );

        // Panggilan AI di luar transaksi; bila gagal tidak ada data tersimpan (503).
        $soal = $pembuat->buat($sumber['teks'], $jumlah, null, $sumber['judul']);

        $aktivitas = DB::transaction(function () use ($user, $sumber, $soal) {
            $a = Aktivitas::create([
                'user_id' => $user->id,
                'topik_id' => $sumber['topik_id'],
                'materi_id' => $sumber['materi_id'],
                'jenis_aktivitas' => Aktivitas::PRACTICE,
                'tingkat_kesulitan' => null,
                'status' => Aktivitas::BERLANGSUNG,
                'waktu_mulai' => now(),
            ]);
            foreach ($soal as $i => $s) {
                Soal::create([
                    'aktivitas_id' => $a->id,
                    'nomor_urut' => $i + 1,
                    'teks_soal' => $s['teks_soal'],
                    'opsi_jawaban' => $s['opsi_jawaban'],
                    'kunci_jawaban' => $s['kunci_jawaban'],
                    'pembahasan' => $s['pembahasan'] !== '' ? $s['pembahasan'] : null,
                    'tingkat_kesulitan' => null,
                ]);
            }

            return $a;
        });

        return ApiResponse::created(
            AktivitasResource::make($this->muat($user->id, $aktivitas->id, true))->resolve(),
            'Soal Practice berhasil dibuat.'
        );
    }

    public function submitAnswer(SubmitAnswerRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $aktivitas = Aktivitas::milikUser($user->id)->where('jenis_aktivitas', Aktivitas::PRACTICE)->findOrFail($id);

        if ($aktivitas->status !== Aktivitas::BERLANGSUNG) {
            throw ValidationException::withMessages(['aktivitas' => ['Practice ini sudah selesai.']]);
        }

        $soal = Soal::where('aktivitas_id', $aktivitas->id)->findOrFail((int) $request->validated('soal_id'));
        if (Jawaban::where('soal_id', $soal->id)->exists()) {
            throw ValidationException::withMessages(['soal_id' => ['Soal ini sudah dijawab.']]);
        }

        $pilihan = (string) $request->validated('jawaban');
        $benar = $pilihan === $soal->kunci_jawaban;
        $feedback = $benar
            ? 'Jawaban Anda benar.'
            : 'Jawaban Anda kurang tepat. Jawaban yang benar adalah '.$soal->kunci_jawaban.'.';

        $selesai = false;
        try {
            DB::transaction(function () use ($soal, $pilihan, $benar, $feedback, $aktivitas, &$selesai) {
                Jawaban::create([
                    'soal_id' => $soal->id,
                    'jawaban_mahasiswa' => $pilihan,
                    'benar' => $benar,
                    'feedback' => $feedback,
                    'dijawab_pada' => now(),
                ]);

                $total = Soal::where('aktivitas_id', $aktivitas->id)->count();
                $dijawab = Jawaban::whereIn('soal_id', Soal::where('aktivitas_id', $aktivitas->id)->select('id'))->count();
                if ($dijawab >= $total) {
                    $jumlahBenar = Jawaban::whereIn('soal_id', Soal::where('aktivitas_id', $aktivitas->id)->select('id'))->where('benar', true)->count();
                    $nilai = Format::persen($jumlahBenar, $total);
                    $aktivitas->update([
                        'status' => Aktivitas::SELESAI,
                        'nilai' => $nilai,
                        'analisis' => 'Anda menjawab benar '.$jumlahBenar.' dari '.$total.' soal Practice.',
                        'waktu_selesai' => now(),
                    ]);
                    $selesai = true;
                }
            });
        } catch (QueryException) {
            // jawaban ganda (permintaan bersamaan) ditolak oleh UNIQUE(soal_id)
            throw ValidationException::withMessages(['soal_id' => ['Soal ini sudah dijawab.']]);
        }

        $soal = Soal::with('jawaban')->findOrFail($soal->id);
        $soal->setRelation('aktivitas', $aktivitas->fresh());

        return ApiResponse::ok([
            'soal' => SoalResource::make($soal)->resolve(),
            'selesai' => $selesai,
            'aktivitas' => $selesai
                ? AktivitasResource::make($this->muat($user->id, $aktivitas->id, false))->resolve()
                : null,
        ], $benar ? 'Jawaban benar.' : 'Jawaban belum tepat.');
    }

    public function result(Request $request, int $id): JsonResponse
    {
        return ApiResponse::ok(
            AktivitasResource::make($this->muat($request->user()->id, $id, true))->resolve(),
            'Hasil Practice dimuat.'
        );
    }
}
