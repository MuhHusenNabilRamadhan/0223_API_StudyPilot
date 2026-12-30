<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Percakapan extends Model
{
    public const RULE_BASED = 'rule_based';

    public const CONTEXTUAL = 'contextual';

    // Tabel hanya punya created_at.
    public const UPDATED_AT = null;

    protected $table = 'percakapan';

    protected $fillable = ['user_id', 'materi_id', 'jenis_ai', 'judul'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function materi(): BelongsTo
    {
        return $this->belongsTo(Materi::class, 'materi_id');
    }

    public function pesan(): HasMany
    {
        return $this->hasMany(Pesan::class, 'percakapan_id');
    }
}
