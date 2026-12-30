<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Soal extends Model
{
    public $timestamps = false;

    protected $table = 'soal';

    protected $fillable = [
        'aktivitas_id', 'nomor_urut', 'teks_soal', 'opsi_jawaban', 'kunci_jawaban', 'pembahasan', 'tingkat_kesulitan',
    ];

    protected $casts = [
        'nomor_urut' => 'integer',
        'opsi_jawaban' => 'array',
    ];

    public function aktivitas(): BelongsTo
    {
        return $this->belongsTo(Aktivitas::class, 'aktivitas_id');
    }

    public function jawaban(): HasOne
    {
        return $this->hasOne(Jawaban::class, 'soal_id');
    }
}
