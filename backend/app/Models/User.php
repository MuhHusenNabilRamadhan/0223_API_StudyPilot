<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'users';

    // id & user_id tidak pernah diisi dari request.
    protected $fillable = ['nama', 'program_studi', 'email', 'password_hash'];

    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        // 'hashed': nilai biasa otomatis di-bcrypt saat disimpan, nilai yang sudah hash tidak di-hash ulang.
        return ['password_hash' => 'hashed'];
    }

    /** RAT memakai kolom password_hash, bukan "password". */
    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function mataKuliah(): HasMany
    {
        return $this->hasMany(MataKuliah::class, 'user_id');
    }

    public function percakapan(): HasMany
    {
        return $this->hasMany(Percakapan::class, 'user_id');
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class, 'user_id');
    }

    public function rekomendasi(): HasMany
    {
        return $this->hasMany(Rekomendasi::class, 'user_id');
    }
}
