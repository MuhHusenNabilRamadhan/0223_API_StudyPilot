<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReplaceFileRequest;
use App\Http\Requests\UpdateMaterialRequest;
use App\Http\Requests\UploadMaterialRequest;
use App\Http\Resources\MateriResource;
use App\Jobs\ProcessMaterialJob;
use App\Models\Materi;
use App\Models\Topik;
use App\Services\FileStorageService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class MaterialController extends Controller
{
    public function __construct(private readonly FileStorageService $penyimpanan)
    {
    }

    private function dasar(Request $request): Builder
    {
        return Materi::milikUser($request->user()->id)->with('topik.mataKuliah');
    }

    private function kirimDaftar(Builder $q): JsonResponse
    {
        $data = $q->orderByDesc('created_at')->orderByDesc('id')->get();

        return ApiResponse::ok(MateriResource::collection($data)->resolve(), 'Daftar materi dimuat.');
    }

    private function cariKata(Builder $q, ?string $kata): Builder
    {
        if ($kata !== null && $kata !== '') {
            $like = Format::like($kata);
            $q->where(static fn ($w) => $w->where('judul_materi', 'like', $like)->orWhere('nama_file', 'like', $like));
        }

        return $q;
    }

    /** TAMBAHAN: semua materi milik mahasiswa (?q=, ?status=). */
    public function all(Request $request): JsonResponse
    {
        $q = $this->cariKata($this->dasar($request), trim((string) $request->query('q', '')));
        $status = (string) $request->query('status', '');
        if (in_array($status, [Materi::MENUNGGU, Materi::DIPROSES, Materi::SIAP, Materi::GAGAL], true)) {
            $q->where('status_pemrosesan', $status);
        }

        return $this->kirimDaftar($q);
    }

    public function index(Request $request, int $id): JsonResponse
    {
        Topik::milikUser($request->user()->id)->findOrFail($id);

        return $this->kirimDaftar($this->dasar($request)->where('topik_id', $id));
    }

    public function search(Request $request, int $id): JsonResponse
    {
        Topik::milikUser($request->user()->id)->findOrFail($id);

        return $this->kirimDaftar($this->cariKata($this->dasar($request)->where('topik_id', $id), trim((string) $request->query('q', ''))));
    }

    public function store(UploadMaterialRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $topik = Topik::milikUser($user->id)->findOrFail($id);
        $judul = $request->validated('judul_materi');

        // Susun daftar item: tiap item = [judul, data-file-tersimpan]
        $disimpan = [];     // lokasi file yang sudah ditulis (untuk dibersihkan bila gagal)
        $baris = [];

        try {
            if ($request->file('file') instanceof UploadedFile) {
                $baris[] = [$judul, $this->penyimpanan->simpanUnggahan($request->file('file'), $user->id)];
            } elseif ($request->input('teks')) {
                $baris[] = [$judul, $this->penyimpanan->simpanTeks((string) $request->input('teks'), $judul, $user->id)];
            } else {
                $gambar = array_values(array_filter((array) $request->file('gambar'), static fn ($f) => $f instanceof UploadedFile));
                foreach ($gambar as $i => $g) {
                    $j = count($gambar) > 1 ? $judul.' ('.($i + 1).')' : $judul;
                    $baris[] = [$j, $this->penyimpanan->simpanUnggahan($g, $user->id)];
                }
            }
            foreach ($baris as [, $info]) {
                $disimpan[] = $info['lokasi'];
            }

            $materi = DB::transaction(function () use ($baris, $topik) {
                $hasil = [];
                foreach ($baris as [$j, $info]) {
                    $hasil[] = Materi::create([
                        'topik_id' => $topik->id,
                        'judul_materi' => mb_substr($j, 0, 150),
                        'nama_file' => $info['nama_file'],
                        'format_file' => $info['format_file'],
                        'ukuran_file' => $info['ukuran_file'],
                        'lokasi_file' => $info['lokasi'],
                        'status_pemrosesan' => Materi::MENUNGGU,
                    ]);
                }

                return $hasil;
            });
        } catch (Throwable $e) {
            foreach ($disimpan as $l) {
                $this->penyimpanan->hapus($l);
            }
            // file yang sempat ditulis sebelum $disimpan terisi
            foreach ($baris as [, $info]) {
                $this->penyimpanan->hapus($info['lokasi']);
            }
            report($e);

            return ApiResponse::error('Materi gagal disimpan. Silakan coba lagi.', 500);
        }

        foreach ($materi as $m) {
            ProcessMaterialJob::dispatch($m->id)->afterResponse();
        }

        $data = $this->dasar($request)->whereIn('id', array_map(static fn ($m) => $m->id, $materi))->orderBy('id')->get();

        return ApiResponse::created(
            MateriResource::collection($data)->resolve(),
            count($materi) > 1 ? 'Materi berhasil diunggah dan sedang diproses.' : 'Materi berhasil diunggah dan sedang diproses.'
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $materi = $this->dasar($request)->findOrFail($id);

        return ApiResponse::ok(MateriResource::make($materi)->resolve(), 'Materi dimuat.');
    }

    public function update(UpdateMaterialRequest $request, int $id): JsonResponse
    {
        $materi = $this->dasar($request)->findOrFail($id);
        $materi->update(['judul_materi' => $request->validated('judul_materi')]);

        return ApiResponse::ok(MateriResource::make($materi->fresh(['topik.mataKuliah']))->resolve(), 'Materi berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $materi = Materi::milikUser($request->user()->id)->findOrFail($id);
        $lokasi = $materi->lokasi_file;

        DB::transaction(static fn () => $materi->delete());
        $this->penyimpanan->hapus($lokasi);

        return ApiResponse::ok(null, 'Materi berhasil dihapus.');
    }

    public function file(Request $request, int $id): BinaryFileResponse|JsonResponse
    {
        $materi = Materi::milikUser($request->user()->id)->findOrFail($id);

        if (! $this->penyimpanan->ada($materi->lokasi_file)) {
            return ApiResponse::error('File materi tidak ditemukan di server.', 404);
        }

        return response()->download(
            $this->penyimpanan->pathAbsolut((string) $materi->lokasi_file),
            FileStorageService::bersihkanNama((string) $materi->nama_file)
        );
    }

    public function replaceFile(ReplaceFileRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $materi = Materi::milikUser($user->id)->findOrFail($id);
        $lamaLokasi = $materi->lokasi_file;

        try {
            $info = $this->penyimpanan->simpanUnggahan($request->file('file'), $user->id);
        } catch (Throwable $e) {
            report($e);

            return ApiResponse::error('File gagal disimpan. Silakan coba lagi.', 500);
        }

        try {
            $materi->forceFill([
                'nama_file' => $info['nama_file'],
                'format_file' => $info['format_file'],
                'ukuran_file' => $info['ukuran_file'],
                'lokasi_file' => $info['lokasi'],
                'status_pemrosesan' => Materi::MENUNGGU,
                'catatan_pemrosesan' => null,
                'teks_hasil' => null,
            ])->save();
        } catch (Throwable $e) {
            $this->penyimpanan->hapus($info['lokasi']);
            report($e);

            return ApiResponse::error('Materi gagal diperbarui. Silakan coba lagi.', 500);
        }

        $this->penyimpanan->hapus($lamaLokasi);
        ProcessMaterialJob::dispatch($materi->id)->afterResponse();

        return ApiResponse::ok(MateriResource::make($materi->fresh(['topik.mataKuliah']))->resolve(), 'File diganti dan sedang diproses ulang.');
    }
}
