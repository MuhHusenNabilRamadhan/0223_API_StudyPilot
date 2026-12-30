<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rekomendasi extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'rekomendasi';

    protected $fillable = [
        'user_id', 'topik_id', 'materi_id', 'isi_rekomendasi', 'tingkat_kesulitan_saran', 'tingkat_penguasaan',
    ];

    protected $casts = ['tingkat_penguasaan' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function topik(): BelongsTo
    {
        return $this->belongsTo(Topik::class, 'topik_id');
    }

    public function materi(): BelongsTo
    {
        return $this->belongsTo(Materi::class, 'materi_id');
    }
}
