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

    private function muat(
        int $userId,
        int $id,
        bool $denganSoal
    ): Aktivitas {
        $with = ['topik.mataKuliah', 'materi'];

        if ($denganSoal) {
            $with[] = 'soal.jawaban';
        }

        return Aktivitas::milikUser($userId)
            ->where('jenis_aktivitas', Aktivitas::PRACTICE)
            ->denganHitungan()
            ->with($with)
            ->findOrFail($id);
    }

    /**
     * Analisis Practice dibuat sebagai atribut sementara.
     * Tidak disimpan ke database.
     */
    private function tambahkanAnalisis(
        Aktivitas $aktivitas
    ): Aktivitas {
        if ($aktivitas->status !== Aktivitas::SELESAI) {
            return $aktivitas;
        }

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

        $aktivitas->setAttribute(
            'analisis',
            "Anda menjawab benar {$benar} dari {$total} soal Practice dengan nilai ".
            round((float) $aktivitas->nilai, 1).'.'
        );

        return $aktivitas;
    }

    public function generate(
        GeneratePracticeRequest $request,
        QuestionGeneratorService $pembuat
    ): JsonResponse {
        $user = $request->user();

        $jumlah = (int) (
            $request->validated('jumlah')
            ?? config('studypilot.practice.default_count', 5)
        );

        $sumber = $this->resolveSumber(
            $user->id,
            $request->filled('materi_id')
                ? (int) $request->validated('materi_id')
                : null,
            $request->filled('topik_id')
                ? (int) $request->validated('topik_id')
                : null
        );

        // AI dipanggil di luar transaksi database.
        $soal = $pembuat->buat(
            $sumber['teks'],
            $jumlah,
            null,
            $sumber['judul']
        );

        if (count($soal) !== $jumlah) {
            throw ValidationException::withMessages([
                'jumlah' => [
                    "Soal Practice harus berjumlah tepat {$jumlah} soal.",
                ],
            ]);
        }

        $aktivitas = DB::transaction(
            function () use ($user, $sumber, $soal) {
                $a = Aktivitas::create([
                    'user_id' => $user->id,
                    'topik_id' => $sumber['topik_id'],
                    'materi_id' => $sumber['materi_id'],
                    'jenis_aktivitas' => Aktivitas::PRACTICE,
                    'tingkat_kesulitan' => 'umum',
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
                        'pembahasan' => $s['pembahasan'] !== ''
                            ? $s['pembahasan']
                            : null,

                        // ENUM database tidak menerima NULL.
                        'tingkat_kesulitan' => 'umum',
                    ]);
                }

                return $a;
            }
        );

        $hasil = $this->muat(
            $user->id,
            $aktivitas->id,
            true
        );

        return ApiResponse::created(
            AktivitasResource::make($hasil)->resolve(),
            'Soal Practice berhasil dibuat.'
        );
    }

    public function submitAnswer(
        SubmitAnswerRequest $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $soalId = (int) $request->validated('soal_id');
        $pilihan = (string) $request->validated('jawaban');

        try {
            $hasilSubmit = DB::transaction(
                function () use (
                    $user,
                    $id,
                    $soalId,
                    $pilihan
                ): array {
                    // Kunci aktivitas agar jawaban tidak diproses
                    // bersamaan oleh dua permintaan.
                    $aktivitas = Aktivitas::milikUser($user->id)
                        ->where(
                            'jenis_aktivitas',
                            Aktivitas::PRACTICE
                        )
                        ->lockForUpdate()
                        ->findOrFail($id);

                    if (
                        $aktivitas->status !== Aktivitas::BERLANGSUNG
                    ) {
                        throw ValidationException::withMessages([
                            'aktivitas' => [
                                'Practice ini sudah selesai.',
                            ],
                        ]);
                    }

                    $soal = Soal::where(
                        'aktivitas_id',
                        $aktivitas->id
                    )
                        ->lockForUpdate()
                        ->findOrFail($soalId);

                    if (
                        Jawaban::where('soal_id', $soal->id)
                            ->exists()
                    ) {
                        throw ValidationException::withMessages([
                            'soal_id' => [
                                'Soal ini sudah dijawab.',
                            ],
                        ]);
                    }

                    $benar = $pilihan === $soal->kunci_jawaban;

                    $feedback = $benar
                        ? 'Jawaban Anda benar.'
                        : 'Jawaban Anda kurang tepat. Jawaban yang benar adalah '.
                            $soal->kunci_jawaban.'.';

                    Jawaban::create([
                        'soal_id' => $soal->id,
                        'jawaban_mahasiswa' => $pilihan,
                        'benar' => $benar,
                        'feedback' => $feedback,
                        'dijawab_pada' => now(),
                    ]);

                    $total = Soal::where(
                        'aktivitas_id',
                        $aktivitas->id
                    )->count();

                    $dijawab = Jawaban::whereIn(
                        'soal_id',
                        Soal::where(
                            'aktivitas_id',
                            $aktivitas->id
                        )->select('id')
                    )->count();

                    $selesai = $total > 0 && $dijawab >= $total;

                    if ($selesai) {
                        $jumlahBenar = Jawaban::whereIn(
                            'soal_id',
                            Soal::where(
                                'aktivitas_id',
                                $aktivitas->id
                            )->select('id')
                        )
                            ->where('benar', true)
                            ->count();

                        $nilai = Format::persen(
                            $jumlahBenar,
                            $total
                        );

                        $aktivitas->update([
                            'status' => Aktivitas::SELESAI,
                            'nilai' => $nilai,
                            'waktu_selesai' => now(),
                        ]);
                    }

                    return [
                        'soal_id' => $soal->id,
                        'benar' => $benar,
                        'selesai' => $selesai,
                        'feedback' => $feedback,
                    ];
                }
            );
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'soal_id' => [
                    'Soal ini sudah dijawab atau tidak dapat diproses.',
                ],
            ]);
        }

        $soal = Soal::with('jawaban')
            ->findOrFail($hasilSubmit['soal_id']);

        $aktivitasTerbaru = Aktivitas::findOrFail($id);

        $soal->setRelation(
            'aktivitas',
            $aktivitasTerbaru
        );

        $hasilAktivitas = null;

        if ($hasilSubmit['selesai']) {
            $hasilAktivitas = $this->tambahkanAnalisis(
                $this->muat(
                    $user->id,
                    $id,
                    true
                )
            );
        }

        $totalSoal = Soal::where('aktivitas_id', $id)->count();
        $dijawabSekarang = Jawaban::whereIn(
            'soal_id',
            Soal::where('aktivitas_id', $id)->select('id')
        )->count();
        $benarSekarang = Jawaban::whereIn(
            'soal_id',
            Soal::where('aktivitas_id', $id)->select('id')
        )->where('benar', true)->count();

        return ApiResponse::ok([
            // Field flat yang langsung dibaca PracticeAnswerFeedbackDto Android
            'question_id' => $soal->id,
            'selected_answer' => $pilihan,
            'is_correct' => (bool) $hasilSubmit['benar'],
            'correct_answer' => (string) $soal->kunci_jawaban,
            'explanation' => (string) ($soal->pembahasan ?: $hasilSubmit['feedback']),
            'answered_count' => $dijawabSekarang,
            'total_questions' => $totalSoal,
            'current_correct_count' => $benarSekarang,

            // Field asli Laravel tetap dipertahankan
            'soal' => SoalResource::make($soal)->resolve(),
            'selesai' => $hasilSubmit['selesai'],
            'aktivitas' => $hasilAktivitas !== null
                ? AktivitasResource::make($hasilAktivitas)->resolve()
                : null,
        ], $hasilSubmit['benar']
            ? 'Jawaban benar.'
            : 'Jawaban belum tepat.');
    }

    public function result(
        Request $request,
        int $id
    ): JsonResponse {
        $aktivitas = $this->muat(
            $request->user()->id,
            $id,
            true
        );

        $aktivitas = $this->tambahkanAnalisis($aktivitas);

        return ApiResponse::ok(
            AktivitasResource::make($aktivitas)->resolve(),
            'Hasil Practice dimuat.'
        );
    }
}