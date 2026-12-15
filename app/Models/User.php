<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_PETUGAS = 'petugas';
    public const ROLE_MUZAKKI = 'muzakki';

    public const ADMIN_ALIASES = ['admin', 'administrator'];
    public const PETUGAS_ALIASES = ['petugas', 'operator'];
    public const STAFF_ALIASES = ['admin', 'administrator', 'petugas', 'operator'];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'nip',
        'no_hp',
        'unit_kerja',
        'is_first_login',
        'temp_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'temp_password',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_first_login' => 'boolean',
        ];
    }

    // Normalisasi role lama (administrator/operator) ke role kanonik (admin/petugas)
    public static function normalizeRole(?string $role): string
    {
        $normalized = strtolower(trim((string) $role));
        return match ($normalized) {
            'administrator', 'admin' => self::ROLE_ADMIN,
            'operator', 'petugas'    => self::ROLE_PETUGAS,
            default                  => $normalized,
        };
    }

    public function canonicalRole(): string
    {
        return self::normalizeRole($this->role);
    }

    public function isAdmin(): bool
    {
        return $this->canonicalRole() === self::ROLE_ADMIN;
    }

    public function isPetugas(): bool
    {
        return $this->canonicalRole() === self::ROLE_PETUGAS;
    }

    public function isStaff(): bool
    {
        return in_array($this->canonicalRole(), [self::ROLE_ADMIN, self::ROLE_PETUGAS], true);
    }
}
