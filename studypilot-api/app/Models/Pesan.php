<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pesan extends Model
{
    public const MAHASISWA = 'mahasiswa';

    public const AI = 'ai';

    public const UPDATED_AT = null;

    protected $table = 'pesan';

    protected $fillable = ['percakapan_id', 'peran', 'isi'];

    public function percakapan(): BelongsTo
    {
        return $this->belongsTo(Percakapan::class, 'percakapan_id');
    }
}
