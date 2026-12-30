<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Materi extends Model
{
    public const MENUNGGU = 'menunggu';

    public const DIPROSES = 'diproses';

    public const SIAP = 'siap';

    public const GAGAL = 'gagal';

    protected $table = 'materi';

    protected $fillable = [
        'topik_id', 'judul_materi', 'nama_file', 'format_file', 'ukuran_file', 'lokasi_file',
        'status_pemrosesan', 'last_opened_at', 'catatan_pemrosesan', 'teks_hasil',
    ];

    // lokasi_file & teks_hasil tidak pernah dikirim ke klien (SRS 6.4); Resource juga tidak memuatnya.
    protected $hidden = ['lokasi_file', 'teks_hasil'];

    protected $casts = [
        'ukuran_file' => 'integer',
        'last_opened_at' => 'datetime',
    ];

    /** Materi milik user lewat topik -> mata kuliah. */
    public function scopeMilikUser(Builder $query, int $userId): Builder
    {
        return $query->whereHas('topik.mataKuliah', static fn (Builder $q) => $q->where('user_id', $userId));
    }

    // Kolom catatan_pemrosesan tidak ada di tabel; catatannya disimpan di cache.
    public function setCatatanPemrosesanAttribute(?string $nilai): void
    {
        $kunci = 'materi_catatan_'.$this->getKey();
        if ($nilai === null || $nilai === '') {
            Cache::forget($kunci);
        } else {
            Cache::forever($kunci, $nilai);
        }
    }

    public function getCatatanPemrosesanAttribute(): ?string
    {
        if (($this->attributes['status_pemrosesan'] ?? null) !== self::GAGAL) {
            return null;
        }

        return Cache::get('materi_catatan_'.$this->getKey())
            ?? 'Materi gagal diproses. Coba proses ulang atau unggah file lain.';
    }

    public function topik(): BelongsTo
    {
        return $this->belongsTo(Topik::class, 'topik_id');
    }

    public function percakapan(): HasMany
    {
        return $this->hasMany(Percakapan::class, 'materi_id');
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class, 'materi_id');
    }
}