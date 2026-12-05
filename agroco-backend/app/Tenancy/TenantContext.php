<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Empresa activa durante la petición o el trabajo en curso.
 *
 * Además de filtrar las consultas de Eloquent (TenantScope), fija las variables de
 * sesión de PostgreSQL que usan las políticas de seguridad a nivel de fila (RLS):
 *   app.tenant_id       id de la empresa activa
 *   app.bypass_tenancy  'on' solo para operaciones de plataforma explícitas
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    private bool $bypass = false;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->syncDatabase();
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->bypass = false;
        $this->syncDatabase();
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function isBypassed(): bool
    {
        return $this->bypass;
    }

    /** Activa el acceso entre empresas para el resto de la petición (operador de plataforma). */
    public function bypass(): void
    {
        $this->bypass = true;
        $this->syncDatabase();
    }

    /**
     * Ejecuta $callback como la empresa indicada y restaura el contexto anterior.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, callable $callback): mixed
    {
        [$previous, $previousBypass] = [$this->tenant, $this->bypass];
        $this->tenant = $tenant;
        $this->bypass = false;
        $this->syncDatabase();

        try {
            return $callback();
        } finally {
            [$this->tenant, $this->bypass] = [$previous, $previousBypass];
            $this->syncDatabase();
        }
    }

    /**
     * Ejecuta $callback sin aislamiento entre empresas (CLI, operador de plataforma).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runWithoutTenancy(callable $callback): mixed
    {
        $previousBypass = $this->bypass;
        $this->bypass = true;
        $this->syncDatabase();

        try {
            return $callback();
        } finally {
            $this->bypass = $previousBypass;
            $this->syncDatabase();
        }
    }

    private function syncDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::select(
            "select set_config('app.tenant_id', ?, false), set_config('app.bypass_tenancy', ?, false)",
            [$this->tenant ? (string) $this->tenant->id : '', $this->bypass ? 'on' : 'off']
        );
    }
}
