<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesSumberLatihan;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateQuizRequest;
use App\Http\Requests\SubmitQuizRequest;
use App\Http\Resources\AktivitasResource;
use App\Models\Aktivitas;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Services\AdaptiveLearningService;
use App\Services\QuestionGeneratorService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    use ResolvesSumberLatihan;

    private const DURASI_MENIT = 10;

    public function __construct(
        private readonly AdaptiveLearningService $adaptif
    ) {
    }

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
            ->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->denganHitungan()
            ->with($with)
            ->findOrFail($id);
    }

    /**
     * Membentuk analisis Quiz saat respons dibuat.
     * Analisis tidak disimpan sebagai kolom database.
     */
    private function tambahkanAnalisis(Aktivitas $aktivitas): Aktivitas
    {
        if ($aktivitas->status !== Aktivitas::SELESAI) {
            return $aktivitas;
        }

        $aktivitas->loadMissing([
            'topik',
            'soal.jawaban',
        ]);

        $daftarSoal = $aktivitas->soal;
        $jumlah = $daftarSoal->count();

        $benar = $daftarSoal->filter(
            static fn ($soal): bool => (bool) $soal->jawaban?->benar
        )->count();

        $penguasaan = null;

        if ($aktivitas->topik_id !== null) {
            foreach (
                $this->adaptif->penguasaanTopikUser(
                    (int) $aktivitas->user_id
                ) as $item
            ) {
                if ($item['topik_id'] === (int) $aktivitas->topik_id) {
                    $penguasaan = $item['tingkat_penguasaan'];
                    break;
                }
            }
        }

        $levelBerikut = AdaptiveLearningService::levelBerikutnya(
            $aktivitas->tingkat_kesulitan,
            $aktivitas->nilai === null
                ? null
                : (float) $aktivitas->nilai
        );

        $analisis = AdaptiveLearningService::susunAnalisis(
            (float) $aktivitas->nilai,
            $benar,
            $jumlah,
            $penguasaan,
            $levelBerikut,
            (string) ($aktivitas->topik?->nama_topik ?? 'ini')
        );

        $aktivitas->setAttribute('analisis', $analisis);

        return $aktivitas;
    }

    public function generate(
        GenerateQuizRequest $request,
        QuestionGeneratorService $pembuat
    ): JsonResponse {
        $user = $request->user();

        $jumlah = (int) (
            $request->validated('jumlah')
            ?? config('studypilot.quiz.default_count', 10)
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

        $level = $this->adaptif->levelUntukQuiz(
            $user->id,
            $sumber['topik_id']
        );

        $soal = $pembuat->buat(
            $sumber['teks'],
            $jumlah,
            $level,
            $sumber['judul']
        );

        // Pengaman tambahan: jangan membuat aktivitas jika jumlah soal tidak tepat.
        if (count($soal) !== $jumlah) {
            throw ValidationException::withMessages([
                'soal' => ['Quiz harus memiliki tepat '.$jumlah.' soal. Silakan coba lagi.'],
            ]);
        }

        $aktivitas = DB::transaction(function () use (
            $user,
            $sumber,
            $soal,
            $level
        ) {
            $a = Aktivitas::create([
                'user_id' => $user->id,
                'topik_id' => $sumber['topik_id'],
                'materi_id' => $sumber['materi_id'],
                'jenis_aktivitas' => Aktivitas::QUIZ,
                'tingkat_kesulitan' => $level,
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
                    'tingkat_kesulitan' => $level,
                ]);
            }

            return $a;
        });

        return ApiResponse::created(
            AktivitasResource::make(
                $this->muat($user->id, $aktivitas->id, true)
            )->resolve(),
            'Quiz berhasil dibuat.'
        );
    }

    public function submit(
        SubmitQuizRequest $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $aktivitas = Aktivitas::milikUser($user->id)
            ->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->findOrFail($id);

        if ($aktivitas->status !== Aktivitas::BERLANGSUNG) {
            throw ValidationException::withMessages([
                'aktivitas' => ['Quiz ini sudah selesai atau dibatalkan.'],
            ]);
        }

        $soal = Soal::where('aktivitas_id', $aktivitas->id)
            ->orderBy('nomor_urut')
            ->get();

        $peta = [];

        foreach ($request->validated('jawaban') as $j) {
            $peta[(int) $j['soal_id']] = (string) $j['jawaban'];
        }

        $idSoal = $soal->pluck('id')
            ->map(static fn ($v) => (int) $v)
            ->all();

        $asing = array_diff(array_keys($peta), $idSoal);

        if ($asing !== []) {
            throw ValidationException::withMessages([
                'jawaban' => ['Terdapat jawaban untuk soal yang bukan bagian dari Quiz ini.'],
            ]);
        }

        $waktuHabis = false;

        DB::transaction(function () use (
            $soal,
            $peta,
            $aktivitas,
            &$waktuHabis
        ) {
            $a = Aktivitas::whereKey($aktivitas->id)
                ->lockForUpdate()
                ->first();

            if ($a === null || $a->status !== Aktivitas::BERLANGSUNG) {
                throw ValidationException::withMessages([
                    'aktivitas' => ['Quiz ini sudah selesai atau dibatalkan.'],
                ]);
            }

            $waktuSubmit = now();

            $waktuHabis = $a->waktu_mulai !== null
                && $a->waktu_mulai->copy()
                    ->addMinutes(self::DURASI_MENIT)
                    ->lte($waktuSubmit);

            $kurang = array_diff($soal->pluck('id')->map(
                static fn ($v) => (int) $v
            )->all(), array_keys($peta));

            // Sebelum 10 menit, semua soal wajib dijawab.
            if (! $waktuHabis && $kurang !== []) {
                throw ValidationException::withMessages([
                    'jawaban' => ['Jawab semua soal sebelum mengirim Quiz.'],
                ]);
            }

            $benar = 0;

            foreach ($soal as $s) {
                $jawabanMahasiswa = $peta[$s->id] ?? '';
                $sudahDijawab = $jawabanMahasiswa !== '';

                $ok = $sudahDijawab
                    && $jawabanMahasiswa === $s->kunci_jawaban;

                $benar += $ok ? 1 : 0;

                Jawaban::create([
                    'soal_id' => $s->id,
                    'jawaban_mahasiswa' => $jawabanMahasiswa,
                    'benar' => $ok,
                    'feedback' => ! $sudahDijawab
                        ? 'Tidak dijawab. Jawaban yang benar adalah '.$s->kunci_jawaban.'.'
                        : ($ok
                            ? 'Jawaban Anda benar.'
                            : 'Jawaban yang benar adalah '.$s->kunci_jawaban.'.'),
                    'dijawab_pada' => $waktuSubmit,
                ]);
            }

            $nilai = Format::persen(
                $benar,
                $soal->count()
            );

            $a->update([
                'status' => Aktivitas::SELESAI,
                'nilai' => $nilai,
                'waktu_selesai' => $waktuSubmit,
            ]);

            // Hanya Quiz yang benar-benar disubmit yang memperbarui adaptif.
            $this->adaptif->perbaruiSetelahSelesai(
                $a->fresh(['materi'])
            );
        });

        $hasil = $this->tambahkanAnalisis(
            $this->muat($user->id, $aktivitas->id, true)
        );

        return ApiResponse::ok(
            AktivitasResource::make($hasil)->resolve(),
            $waktuHabis
                ? 'Waktu Quiz habis. Jawaban yang kosong dinilai salah dan Quiz telah dikumpulkan.'
                : 'Quiz selesai.'
        );
    }

    /**
     * Quiz dibatalkan dan tidak dihitung ke nilai/adaptif.
     */
    public function abort(Request $request, int $id): JsonResponse
    {
        $aktivitas = Aktivitas::milikUser($request->user()->id)
            ->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->findOrFail($id);

        if ($aktivitas->status !== Aktivitas::BERLANGSUNG) {
            throw ValidationException::withMessages([
                'aktivitas' => ['Quiz ini sudah selesai atau dibatalkan.'],
            ]);
        }

        $aktivitas->update([
            'status' => Aktivitas::TIDAK_DIHITUNG,
            'waktu_selesai' => now(),
        ]);

        return ApiResponse::ok(
            AktivitasResource::make(
                $this->muat(
                    $request->user()->id,
                    $id,
                    false
                )
            )->resolve(),
            'Quiz dibatalkan dan tidak dihitung.'
        );
    }

    public function result(Request $request, int $id): JsonResponse
    {
        $aktivitas = $this->muat(
            $request->user()->id,
            $id,
            true
        );

        if ($aktivitas->status !== Aktivitas::SELESAI) {
            throw ValidationException::withMessages([
                'aktivitas' => ['Hasil tersedia setelah Quiz diselesaikan.'],
            ]);
        }

        $aktivitas = $this->tambahkanAnalisis($aktivitas);

        return ApiResponse::ok(
            AktivitasResource::make($aktivitas)->resolve(),
            'Hasil Quiz dimuat.'
        );
    }
}
