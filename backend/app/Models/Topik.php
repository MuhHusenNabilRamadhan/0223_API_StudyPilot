<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Topik extends Model
{
    protected $table = 'topik';

    protected $fillable = ['mata_kuliah_id', 'nama_topik', 'pertemuan_ke', 'deskripsi'];

    protected $casts = ['pertemuan_ke' => 'integer'];

    /** Topik milik user lewat mata kuliahnya. */
    public function scopeMilikUser(Builder $query, int $userId): Builder
    {
        return $query->whereHas('mataKuliah', static fn (Builder $q) => $q->where('user_id', $userId));
    }

    public function mataKuliah(): BelongsTo
    {
        return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id');
    }

    public function materi(): HasMany
    {
        return $this->hasMany(Materi::class, 'topik_id');
    }
}
