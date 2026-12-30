<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Percakapan */
class PercakapanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $atribut = $this->resource->getAttributes();
        if (array_key_exists('jumlah_pesan', $atribut)) {
            $jumlahPesan = (int) $atribut['jumlah_pesan'];
        } elseif ($this->resource->relationLoaded('pesan')) {
            $jumlahPesan = $this->resource->pesan->count();
        } else {
            $jumlahPesan = (int) $this->resource->pesan()->count();
        }

        return [
            'id' => (int) $this->id,
            'jenis_ai' => $this->jenis_ai,
            'materi_id' => $this->materi_id === null ? null : (int) $this->materi_id,
            'materi_judul' => $this->materi?->judul_materi,
            'judul' => $this->judul,
            'jumlah_pesan' => $jumlahPesan,
            'created_at' => Format::tanggal($this->created_at),
            // Terisi hanya bila relasi 'pesan' sudah di-load (endpoint detail / daftar per-materi).
            'pesan' => $this->resource->relationLoaded('pesan')
                ? PesanResource::collection($this->resource->pesan)->resolve()
                : null,
        ];
    }
}
