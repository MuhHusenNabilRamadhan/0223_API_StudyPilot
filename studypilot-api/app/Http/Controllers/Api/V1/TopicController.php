<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TopicRequest;
use App\Http\Resources\TopikResource;
use App\Models\MataKuliah;
use App\Models\Materi;
use App\Models\Topik;
use App\Services\FileStorageService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TopicController extends Controller
{
    private function dasar(Request $request): Builder
    {
        return Topik::milikUser($request->user()->id)
            ->with('mataKuliah:id,nama_mk')
            ->withCount('materi as jumlah_materi');
    }

    private function cari(Builder $q, ?string $kata): Builder
    {
        if ($kata !== null && $kata !== '') {
            $like = Format::like($kata);
            $q->where('nama_topik', 'like', $like);
        }

        return $q;
    }

    private function kirim(Builder $q): JsonResponse
    {
        $data = $q->orderBy('mata_kuliah_id')->orderByRaw('pertemuan_ke IS NULL, pertemuan_ke')->orderBy('id')->get();

        return ApiResponse::ok(TopikResource::collection($data)->resolve(), 'Daftar topik dimuat.');
    }

    /** TAMBAHAN: semua topik milik mahasiswa (?q=). */
    public function all(Request $request): JsonResponse
    {
        return $this->kirim($this->cari($this->dasar($request), trim((string) $request->query('q', ''))));
    }

    public function index(Request $request, int $id): JsonResponse
    {
        MataKuliah::milikUser($request->user()->id)->findOrFail($id);

        return $this->kirim($this->dasar($request)->where('mata_kuliah_id', $id));
    }

    public function search(Request $request, int $id): JsonResponse
    {
        MataKuliah::milikUser($request->user()->id)->findOrFail($id);

        return $this->kirim($this->cari($this->dasar($request)->where('mata_kuliah_id', $id), trim((string) $request->query('q', ''))));
    }

    public function store(TopicRequest $request, int $id): JsonResponse
    {
        $mk = MataKuliah::milikUser($request->user()->id)->findOrFail($id);
        $topik = Topik::create($request->validated() + ['mata_kuliah_id' => $mk->id]);
        $topik = $this->dasar($request)->findOrFail($topik->id);

        return ApiResponse::created(TopikResource::make($topik)->resolve(), 'Topik berhasil ditambahkan.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $topik = $this->dasar($request)->findOrFail($id);

        return ApiResponse::ok(TopikResource::make($topik)->resolve(), 'Topik dimuat.');
    }

    public function update(TopicRequest $request, int $id): JsonResponse
    {
        $topik = Topik::milikUser($request->user()->id)->findOrFail($id);
        $topik->update($request->validated());
        $topik = $this->dasar($request)->findOrFail($id);

        return ApiResponse::ok(TopikResource::make($topik)->resolve(), 'Topik berhasil diperbarui.');
    }

    public function destroy(Request $request, FileStorageService $penyimpanan, int $id): JsonResponse
    {
        $topik = Topik::milikUser($request->user()->id)->findOrFail($id);
        $lokasi = Materi::where('topik_id', $topik->id)->pluck('lokasi_file')->all();

        DB::transaction(static fn () => $topik->delete());

        foreach ($lokasi as $l) {
            $penyimpanan->hapus($l);
        }

        return ApiResponse::ok(null, 'Topik berhasil dihapus.');
    }
}
