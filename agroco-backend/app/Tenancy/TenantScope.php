<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtra por la empresa activa. Sin empresa activa no filtra: en las rutas protegidas
 * el middleware ResolveTenant garantiza que siempre haya una, y en producción la
 * seguridad a nivel de fila de PostgreSQL no devuelve filas sin contexto (fail closed).
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed() || ! $context->hasTenant()) {
            return;
        }

        $builder->where($model->qualifyColumn('tenant_id'), $context->id());
    }
}
