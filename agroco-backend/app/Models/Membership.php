<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pertenencia de un usuario a una empresa, con su rol dentro de ella.
 * Los roles y permisos completos llegan en el paso de autenticación (ADR-006).
 */
class Membership extends Model
{
    public const ROLE_PRODUCER = 'productor';

    protected $fillable = ['tenant_id', 'user_id', 'role'];

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
