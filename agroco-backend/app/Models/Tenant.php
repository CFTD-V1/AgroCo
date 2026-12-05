<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Empresa cliente de la plataforma (distribuidor, molino, cooperativa).
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['slug', 'name', 'nit', 'status', 'settings'];

    protected $casts = [
        'settings' => 'array',
    ];

    /** El id interno sigue siendo bigint; uuid es el identificador público (UUIDv7). */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Empresa donde quedan los usuarios que se registran solos en la app. */
    public static function default(): self
    {
        return static::firstOrCreate(
            ['slug' => config('tenancy.default_tenant.slug')],
            ['name' => config('tenancy.default_tenant.name'), 'status' => self::STATUS_ACTIVE]
        );
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
