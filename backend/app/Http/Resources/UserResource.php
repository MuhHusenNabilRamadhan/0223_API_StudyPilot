<?php

namespace App\Http\Resources;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'nama' => $this->nama,
            'program_studi' => $this->program_studi,
            'email' => $this->email,
            'created_at' => Format::tanggal($this->created_at),
        ];
    }
}
