<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Rekomendasi */
class RekomendasiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'topik_id' => $this->topik_id === null ? null : (int) $this->topik_id,
            'topik_nama' => $this->topik?->nama_topik,
            'materi_id' => $this->materi_id === null ? null : (int) $this->materi_id,
            'materi_judul' => $this->materi?->judul_materi,
            'isi_rekomendasi' => $this->isi_rekomendasi,
            'tingkat_kesulitan_saran' => $this->tingkat_kesulitan_saran,
            'tingkat_penguasaan' => $this->tingkat_penguasaan === null ? null : (float) $this->tingkat_penguasaan,
            'created_at' => Format::tanggal($this->created_at),
        ];
    }
}
