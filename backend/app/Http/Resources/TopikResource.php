<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Topik */
class TopikResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $atribut = $this->resource->getAttributes();
        $jumlahMateri = array_key_exists('jumlah_materi', $atribut)
            ? (int) $atribut['jumlah_materi']
            : (int) $this->resource->materi()->count();

        return [
            'id' => (int) $this->id,
            'mata_kuliah_id' => (int) $this->mata_kuliah_id,
            'mata_kuliah_nama' => $this->mataKuliah?->nama_mk,
            'nama_topik' => $this->nama_topik,
            'pertemuan_ke' => $this->pertemuan_ke === null ? null : (int) $this->pertemuan_ke,
            'deskripsi' => $this->deskripsi,
            'jumlah_materi' => $jumlahMateri,
            'created_at' => Format::tanggal($this->created_at),
            'updated_at' => Format::tanggal($this->updated_at),
        ];
    }
}
