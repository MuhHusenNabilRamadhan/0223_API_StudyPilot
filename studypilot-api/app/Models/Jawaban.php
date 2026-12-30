<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Jawaban extends Model
{
    public $timestamps = false;

    // Nama tabel tunggal "jawaban" (bukan "jawabans").
    protected $table = 'jawaban';

    protected $fillable = ['soal_id', 'jawaban_mahasiswa', 'benar', 'feedback', 'dijawab_pada'];

    protected $casts = [
        'benar' => 'boolean',
        'dijawab_pada' => 'datetime',
    ];

    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class, 'soal_id');
    }
}
