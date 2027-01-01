<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'phone', 'branch'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // Tiga peran: admin & staf (orang dalam toko), customer (pelanggan).
    public const ROLES = [
        'admin' => 'Admin',
        'staf' => 'Staf',
        'customer' => 'Customer',
    ];

    // Peran yang bisa dibuat admin di menu Akun.
    public const INTERNAL_ROLES = ['admin', 'staf'];

    public function isOwner(): bool
    {
        return $this->role === 'admin';
    }

    public function isStaff(): bool
    {
        return $this->role === 'staf';
    }

    // Admin atau staf: boleh masuk panel toko.
    public function isInternal(): bool
    {
        return in_array($this->role, self::INTERNAL_ROLES, true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
