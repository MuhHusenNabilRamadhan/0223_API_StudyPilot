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

    public function __construct(private readonly AdaptiveLearningService $adaptif)
    {
    }

    private function muat(int $userId, int $id, bool $denganSoal): Aktivitas
    {
        $with = ['topik.mataKuliah', 'materi'];
        if ($denganSoal) {
            $with[] = 'soal.jawaban';
        }

        return Aktivitas::milikUser($userId)->where('jenis_aktivitas', Aktivitas::QUIZ)
            ->denganHitungan()->with($with)->findOrFail($id);
    }

    public function generate(GenerateQuizRequest $request, QuestionGeneratorService $pembuat): JsonResponse
    {
        $user = $request->user();
        $jumlah = (int) ($request->validated('jumlah') ?? config('studypilot.quiz.default_count', 10));

        $sumber = $this->resolveSumber(
            $user->id,
            $request->filled('materi_id') ? (int) $request->validated('materi_id') : null,
            $request->filled('topik_id') ? (int) $request->validated('topik_id') : null
        );

        $level = $this->adaptif->levelUntukQuiz($user->id, $sumber['topik_id']);
        $soal = $pembuat->buat($sumber['teks'], $jumlah, $level, $sumber['judul']);

        $aktivitas = DB::transaction(function () use ($user, $sumber, $soal, $level) {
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
                    'pembahasan' => $s['pembahasan'] !== '' ? $s['pembahasan'] : null,
                    'tingkat_kesulitan' => $level,
                ]);
            }

            return $a;
        });

        return ApiResponse::created(
            AktivitasResource::make($this->muat($user->id, $aktivitas->id, true))->resolve(),
            'Quiz berhasil dibuat.'
        );
    }

    public function submit(SubmitQuizRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $aktivitas = Aktivitas::milikUser($user->id)->where('jenis_aktivitas', Aktivitas::QUIZ)->with(['topik', 'materi'])->findOrFail($id);

        if ($aktivitas->status !== Aktivitas::BERLANGSUNG) {
            throw ValidationException::withMessages(['aktivitas' => ['Quiz ini sudah selesai atau dibatalkan.']]);
        }

        $soal = Soal::where('aktivitas_id', $aktivitas->id)->orderBy('nomor_urut')->get();
        $peta = [];
        foreach ($request->validated('jawaban') as $j) {
            $peta[(int) $j['soal_id']] = (string) $j['jawaban'];
        }

        // FR-087: semua soal harus dijawab, dan tidak boleh ada soal asing.
        $idSoal = $soal->pluck('id')->map(static fn ($v) => (int) $v)->all();
        $kurang = array_diff($idSoal, array_keys($peta));
        $asing = array_diff(array_keys($peta), $idSoal);
        if ($kurang !== [] || $asing !== []) {
            throw ValidationException::withMessages(['jawaban' => ['Jawab semua soal sebelum mengirim Quiz.']]);
        }

        DB::transaction(function () use ($soal, $peta, $aktivitas) {
            // Kunci baris aktivitas agar kiriman ganda tidak menghitung dua kali.
            $a = Aktivitas::whereKey($aktivitas->id)->lockForUpdate()->first();
            if ($a === null || $a->status !== Aktivitas::BERLANGSUNG) {
                throw ValidationException::withMessages(['aktivitas' => ['Quiz ini sudah selesai atau dibatalkan.']]);
            }

            $benar = 0;
            foreach ($soal as $s) {
                $ok = $peta[$s->id] === $s->kunci_jawaban;
                $benar += $ok ? 1 : 0;
                Jawaban::create([
                    'soal_id' => $s->id,
                    'jawaban_mahasiswa' => $peta[$s->id],
                    'benar' => $ok,
                    'feedback' => $ok ? 'Jawaban Anda benar.' : 'Jawaban yang benar adalah '.$s->kunci_jawaban.'.',
                    'dijawab_pada' => now(),
                ]);
            }

            $nilai = Format::persen($benar, $soal->count());
            $aktivitas->update([
                'status' => Aktivitas::SELESAI,
                'nilai' => $nilai,
                'waktu_selesai' => now(),
            ]);

            $hasil = $this->adaptif->perbaruiSetelahSelesai($aktivitas->fresh(['materi']));
            $aktivitas->update([
                'analisis' => AdaptiveLearningService::susunAnalisis(
                    $nilai, $benar, $soal->count(), $hasil['penguasaan'], $hasil['level_berikut'],
                    (string) ($aktivitas->topik?->nama_topik ?? 'ini')
                ),
            ]);
        });

        return ApiResponse::ok(
            AktivitasResource::make($this->muat($user->id, $aktivitas->id, true))->resolve(),
            'Quiz selesai.'
        );
    }

    /** TAMBAHAN (FR-088): Quiz dibatalkan, tidak dihitung ke nilai/adaptif. */
    public function abort(Request $request, int $id): JsonResponse
    {
        $aktivitas = Aktivitas::milikUser($request->user()->id)->where('jenis_aktivitas', Aktivitas::QUIZ)->findOrFail($id);

        if ($aktivitas->status !== Aktivitas::BERLANGSUNG) {
            throw ValidationException::withMessages(['aktivitas' => ['Quiz ini sudah selesai atau dibatalkan.']]);
        }
        $aktivitas->update(['status' => Aktivitas::TIDAK_DIHITUNG, 'waktu_selesai' => now()]);

        return ApiResponse::ok(
            AktivitasResource::make($this->muat($request->user()->id, $id, false))->resolve(),
            'Quiz dibatalkan dan tidak dihitung.'
        );
    }

    public function result(Request $request, int $id): JsonResponse
    {
        $a = $this->muat($request->user()->id, $id, true);
        if ($a->status !== Aktivitas::SELESAI) {
            throw ValidationException::withMessages(['aktivitas' => ['Hasil tersedia setelah Quiz diselesaikan.']]);
        }

        return ApiResponse::ok(AktivitasResource::make($a)->resolve(), 'Hasil Quiz dimuat.');
    }
}
