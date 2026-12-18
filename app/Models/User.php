<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected $attributes = ['role' => 'kasir', 'is_active' => true];

    public const ROLES = [
        'owner' => 'Owner',
        'akuntan' => 'Admin Keuangan / Akuntan',
        'kasir' => 'Kasir',
        'pic' => 'PIC Inventaris',
        'ga' => 'General Affairs (GA)',
        'marketing' => 'Marketing',
        'super_admin' => 'Super Admin (Monitoring Tim)',
        'cs' => 'CS / Frontline',
        'gudang' => 'Gudang (keluar-masuk barang)',
    ];

    /** Peran yang mewarisi hak akses peran lain. CS frontline = hak akses Kasir. */
    public const ROLE_INHERITS = ['cs' => ['kasir']];

    public function hasRole(string ...$roles): bool
    {
        return $this->role === 'owner' || in_array($this->role, $roles, true)
            || array_intersect(self::ROLE_INHERITS[$this->role] ?? [], $roles) !== [];
    }

    /** Data karyawan (penggajian) yang ditautkan ke akun ini, untuk absensi. */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
