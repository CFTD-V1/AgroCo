<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Segunda barrera de aislamiento (ADR-002): aunque una consulta olvide filtrar por
 * empresa, PostgreSQL solo devuelve filas de la empresa fijada en la sesión.
 *
 * - Sin empresa fijada (app.tenant_id vacío) no se ve ninguna fila: falla cerrado.
 * - app.bypass_tenancy = 'on' lo activa solo TenantContext para el operador de plataforma.
 * - FORCE aplica las políticas también al dueño de las tablas.
 *
 * Importante: los superusuarios y los roles con BYPASSRLS ignoran RLS siempre.
 * En producción la app debe conectarse con un rol sin esos atributos.
 */
return new class extends Migration
{
    private const TABLES = ['lots', 'soil_analyses', 'fertilizer_plans', 'soil_reports', 'chat_messages'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} enable row level security");
            DB::statement("alter table {$table} force row level security");
            DB::statement("drop policy if exists tenant_isolation on {$table}");
            DB::statement(<<<SQL
                create policy tenant_isolation on {$table}
                using (
                    current_setting('app.bypass_tenancy', true) = 'on'
                    or tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint
                )
                with check (
                    current_setting('app.bypass_tenancy', true) = 'on'
                    or tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint
                )
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement("drop policy if exists tenant_isolation on {$table}");
            DB::statement("alter table {$table} no force row level security");
            DB::statement("alter table {$table} disable row level security");
        }
    }
};
