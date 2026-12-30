<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CourseRequest;
use App\Http\Resources\MataKuliahResource;
use App\Models\MataKuliah;
use App\Models\Materi;
use App\Services\FileStorageService;
use App\Support\ApiResponse;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseController extends Controller
{
    private function daftar(Request $request, ?string $kata = null): JsonResponse
    {
        $q = MataKuliah::milikUser($request->user()->id)->withCount('topik as jumlah_topik');
        if ($kata !== null && $kata !== '') {
            $like = Format::like($kata);
            $q->where(static fn ($w) => $w->where('nama_mk', 'like', $like)->orWhere('kode_mk', 'like', $like));
        }
        $data = $q->orderBy('nama_mk')->get();

        return ApiResponse::ok(MataKuliahResource::collection($data)->resolve(), 'Daftar mata kuliah dimuat.');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->daftar($request);
    }

    public function search(Request $request): JsonResponse
    {
        return $this->daftar($request, trim((string) $request->query('q', '')));
    }

    public function store(CourseRequest $request): JsonResponse
    {
        $mk = MataKuliah::create($request->validated() + ['user_id' => $request->user()->id]);
        $mk = MataKuliah::withCount('topik as jumlah_topik')->findOrFail($mk->id);

        return ApiResponse::created(MataKuliahResource::make($mk)->resolve(), 'Mata kuliah berhasil ditambahkan.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $mk = MataKuliah::milikUser($request->user()->id)->withCount('topik as jumlah_topik')->findOrFail($id);

        return ApiResponse::ok(MataKuliahResource::make($mk)->resolve(), 'Mata kuliah dimuat.');
    }

    public function update(CourseRequest $request, int $id): JsonResponse
    {
        $mk = MataKuliah::milikUser($request->user()->id)->findOrFail($id);
        $mk->update($request->validated());
        $mk = MataKuliah::withCount('topik as jumlah_topik')->findOrFail($mk->id);

        return ApiResponse::ok(MataKuliahResource::make($mk)->resolve(), 'Mata kuliah berhasil diperbarui.');
    }

    public function destroy(Request $request, FileStorageService $penyimpanan, int $id): JsonResponse
    {
        $mk = MataKuliah::milikUser($request->user()->id)->findOrFail($id);

        // Kumpulkan file fisik sebelum baris dihapus (cascade).
        $lokasi = Materi::whereHas('topik', static fn ($q) => $q->where('mata_kuliah_id', $mk->id))
            ->pluck('lokasi_file')->all();

        DB::transaction(static fn () => $mk->delete());

        foreach ($lokasi as $l) {
            $penyimpanan->hapus($l);
        }

        return ApiResponse::ok(null, 'Mata kuliah berhasil dihapus.');
    }
}
