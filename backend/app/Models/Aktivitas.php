<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aktivitas extends Model
{
    public const PRACTICE = 'practice';

    public const QUIZ = 'quiz';

    public const BERLANGSUNG = 'berlangsung';

    public const SELESAI = 'selesai';

    public const GAGAL = 'gagal';

    public const TIDAK_DIHITUNG = 'tidak_dihitung';

    // waktu_mulai / waktu_selesai diisi manual.
    public $timestamps = false;

    protected $table = 'aktivitas';

    protected $fillable = [
        'user_id', 'topik_id', 'materi_id', 'jenis_aktivitas', 'tingkat_kesulitan', 'status',
        'nilai', 'waktu_mulai', 'waktu_selesai',
    ];

    protected $casts = [
        'nilai' => 'float',
        'waktu_mulai' => 'datetime',
        'waktu_selesai' => 'datetime',
    ];

    public function scopeMilikUser(Builder $query, int $userId): Builder
    {
        return $query->where($this->getTable().'.user_id', $userId);
    }

    /** Menambah jumlah_soal, jumlah_dijawab, jumlah_benar tanpa N+1. */
    public function scopeDenganHitungan(Builder $query): Builder
    {
        return $query->withCount([
            'soal as jumlah_soal',
            'soal as jumlah_dijawab' => static fn (Builder $q) => $q->whereHas('jawaban'),
            'soal as jumlah_benar' => static fn (Builder $q) => $q->whereHas('jawaban', static fn (Builder $j) => $j->where('benar', true)),
        ]);
    }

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

    public function soal(): HasMany
    {
        return $this->hasMany(Soal::class, 'aktivitas_id')->orderBy('nomor_urut');
    }
}
