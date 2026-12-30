<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\MataKuliah */
class MataKuliahResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // jumlah_topik: dari withCount('topik as jumlah_topik') bila ada, selain itu dihitung.
        $atribut = $this->resource->getAttributes();
        $jumlahTopik = array_key_exists('jumlah_topik', $atribut)
            ? (int) $atribut['jumlah_topik']
            : (int) $this->resource->topik()->count();

        return [
            'id' => (int) $this->id,
            'kode_mk' => $this->kode_mk,
            'nama_mk' => $this->nama_mk,
            'deskripsi' => $this->deskripsi,
            'jumlah_topik' => $jumlahTopik,
            'created_at' => Format::tanggal($this->created_at),
            'updated_at' => Format::tanggal($this->updated_at),
        ];
    }
}
