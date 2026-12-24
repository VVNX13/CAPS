<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isKitchen(): bool
    {
        return $this->role === 'dapur';
    }

    /**
     * Where this account lands after login: the KDS for the kitchen,
     * the owner dashboard for everyone else.
     */
    public function homeUrl(): string
    {
        return $this->isKitchen() ? route('dapur.dashboard') : route('owner.dashboard');
    }

    /**
     * Every owner type this account may see.
     *
     * @return list<string>
     */
    public function ownerTypes(): array
    {
        return match ($this->role) {
            'owner_minuman' => ['minuman'],
            'owner_makanan' => ['makanan'],
            default         => ['makanan', 'minuman'],
        };
    }

    public function canManage(string $ownerType): bool
    {
        return in_array($ownerType, $this->ownerTypes(), true);
    }

    /**
     * Primary owner type, used where a single scope has to be picked.
     */
    public function getOwnerTypeAttribute(): string
    {
        return $this->ownerTypes()[0];
    }

    /**
     * Human readable scope, e.g. "Makanan", "Minuman", "Semua Kategori".
     */
    public function scopeLabel(): string
    {
        return match ($this->role) {
            'owner_minuman' => 'Minuman',
            'owner_makanan' => 'Makanan',
            'dapur'         => 'Dapur',
            default         => 'Semua Kategori',
        };
    }

    /**
     * Badge text, e.g. "MAKANAN", "MINUMAN", "KASIR", "DAPUR".
     */
    public function scopeBadge(): string
    {
        return match ($this->role) {
            'admin' => 'KASIR',
            'dapur' => 'DAPUR',
            default => strtoupper($this->ownerType),
        };
    }

    /**
     * Label for the button that moves a pending item into production.
     */
    public function startWorkingLabel(): string
    {
        return match ($this->role) {
            'owner_minuman' => 'Mulai Buat Minuman',
            'owner_makanan' => 'Mulai Masak',
            default         => 'Mulai Proses',
        };
    }

    public function cashShifts(): HasMany
    {
        return $this->hasMany(CashShift::class);
    }

    public function activeCashShift(): ?CashShift
    {
        return $this->cashShifts()->where('status', 'open')->latest('id')->first();
    }
}
