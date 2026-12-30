<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Metadata materi. teks_hasil dan lokasi_file TIDAK PERNAH dikirim (SRS 6.4).
 *
 * @mixin \App\Models\Materi
 */
class MateriResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $topik = $this->topik;

        return [
            'id' => (int) $this->id,
            'topik_id' => (int) $this->topik_id,
            'topik_nama' => $topik?->nama_topik,
            'mata_kuliah_id' => $topik?->mata_kuliah_id === null ? null : (int) $topik->mata_kuliah_id,
            'mata_kuliah_nama' => $topik?->mataKuliah?->nama_mk,
            'judul_materi' => $this->judul_materi,
            'nama_file' => $this->nama_file,
            'format_file' => $this->format_file,
            'ukuran_file' => $this->ukuran_file === null ? null : (int) $this->ukuran_file,
            'status_pemrosesan' => $this->status_pemrosesan,
            'catatan_pemrosesan' => $this->catatan_pemrosesan,
            'created_at' => Format::tanggal($this->created_at),
            'updated_at' => Format::tanggal($this->updated_at),
        ];
    }
}
