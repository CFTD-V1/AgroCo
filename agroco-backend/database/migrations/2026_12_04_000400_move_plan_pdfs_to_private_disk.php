<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Los PDF de planes estaban en el disco público (servidos por /storage sin firma ni
 * vencimiento). Se mueven al disco privado 'plans' con ruta {tenant_id}/{uuid}.pdf y
 * se borran las copias públicas, incluidas las versiones viejas que nunca se limpiaban.
 */
return new class extends Migration
{
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('plans');

        if (! $public->exists('plans')) {
            return;
        }

        $this->withoutRowLevelSecurity(function () use ($public, $private) {
            // Más reciente primero: si hay varias versiones de un plan, gana la última.
            $files = collect($public->files('plans'))
                ->sortByDesc(fn (string $path) => $public->lastModified($path));

            foreach ($files as $path) {
                if (! preg_match('/^plan_fertilizacion_(\d+)_/', basename($path), $m)) {
                    continue;
                }

                $plan = DB::table('fertilizer_plans')->where('id', (int) $m[1])->first(['tenant_id', 'uuid']);
                $target = $plan ? "{$plan->tenant_id}/{$plan->uuid}.pdf" : null;

                if ($target && ! $private->exists($target)) {
                    $private->put($target, $public->get($path));
                }

                $public->delete($path);
            }
        });

        if ($public->files('plans') === []) {
            $public->deleteDirectory('plans');
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás a propósito: no se vuelven a publicar los PDF.
    }

    /** RLS con FORCE aplica también al dueño de las tablas (ADR-0002). */
    private function withoutRowLevelSecurity(callable $callback): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        if ($pgsql) {
            DB::select("select set_config('app.bypass_tenancy', 'on', false)");
        }

        try {
            $callback();
        } finally {
            if ($pgsql) {
                DB::select("select set_config('app.bypass_tenancy', 'off', false)");
            }
        }
    }
};
