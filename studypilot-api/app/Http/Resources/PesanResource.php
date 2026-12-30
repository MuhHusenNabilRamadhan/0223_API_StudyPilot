<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Pesan */
class PesanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'percakapan_id' => (int) $this->percakapan_id,
            'peran' => $this->peran,
            'isi' => $this->isi,
            // true/false hanya untuk jawaban AI Contextual; null untuk pesan mahasiswa & Rule-Based AI.
            'bersumber_materi' => $this->resource->getAttribute('bersumber_materi') === null
            ? null
            : (bool) $this->resource->getAttribute('bersumber_materi'),
            'created_at' => Format::tanggal($this->created_at),
        ];
    }
}
