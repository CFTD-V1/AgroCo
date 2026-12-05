<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marca un modelo de negocio como propiedad de una empresa.
 *
 * - Filtra todas las consultas por la empresa activa (TenantScope).
 * - Asigna tenant_id al crear: empresa activa, o la del registro padre si el modelo
 *   define tenantIdFromParent() (p. ej. un análisis hereda la empresa de su lote).
 * - Invariante: un registro nunca cambia de empresa.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $tenantId = app(TenantContext::class)->id();
            $parentTenantId = method_exists($model, 'tenantIdFromParent') ? $model->tenantIdFromParent() : null;

            if ($tenantId !== null && $parentTenantId !== null && $tenantId !== $parentTenantId) {
                throw new CrossTenantReferenceException(sprintf(
                    '%s no puede colgar de un registro de otra empresa.',
                    class_basename($model)
                ));
            }

            $tenantId ??= $parentTenantId;

            if ($tenantId === null) {
                throw new MissingTenantException(sprintf(
                    'No se puede crear %s sin empresa: no hay empresa activa ni registro padre.',
                    class_basename($model)
                ));
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id') && $model->getOriginal('tenant_id') !== null) {
                throw new TenantImmutableException(sprintf(
                    '%s #%s no puede cambiar de empresa.',
                    class_basename($model),
                    $model->getKey()
                ));
            }
        });
    }

    /** tenant_id es interno: no sale en las respuestas JSON. */
    public function initializeBelongsToTenant(): void
    {
        $this->makeHidden('tenant_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
