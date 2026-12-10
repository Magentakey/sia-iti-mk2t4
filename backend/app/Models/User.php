<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUlids, Notifiable;

    protected $fillable = [
        'study_program_id', 'username', 'name', 'email', 'google_email',
        'password', 'role', 'status', 'identity_number', 'phone', 'photo_path', 'entry_year',
    ];

    // Kolom verifikasi dua langkah tidak pernah mass-assignable; hanya App\Support\TwoFactor yang mengisinya.

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
