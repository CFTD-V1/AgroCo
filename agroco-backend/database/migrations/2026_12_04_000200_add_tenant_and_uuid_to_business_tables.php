<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Todo registro de negocio pasa a pertenecer a una empresa (tenant_id) y recibe un
 * identificador público (uuid). Los datos existentes van a la empresa por defecto,
 * "AgroCo directo", y cada usuario existente queda como miembro de ella.
 *
 * Las filas hijas heredan la empresa del padre: análisis ← lote, plan ← análisis,
 * informe ← lote. Así un análisis nunca queda en otra empresa que su lote.
 */
return new class extends Migration
{
    /** Tabla => tabla padre de la que hereda la empresa (null = empresa por defecto). */
    private const TABLES = [
        'lots' => null,
        'soil_analyses' => ['lots', 'lot_id'],
        'fertilizer_plans' => ['soil_analyses', 'soil_analysis_id'],
        'soil_reports' => ['lots', 'lot_id'],
        'chat_messages' => null,
    ];

    public function up(): void
    {
        $now = now();

        DB::table('tenants')->insertOrIgnore([
            'uuid' => (string) Str::uuid7(),
            'slug' => config('tenancy.default_tenant.slug'),
            'name' => config('tenancy.default_tenant.name'),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $defaultId = DB::table('tenants')->where('slug', config('tenancy.default_tenant.slug'))->value('id');

        DB::statement(
            'insert into memberships (tenant_id, user_id, role, created_at, updated_at)
             select ?, id, ?, ?, ? from users
             on conflict (tenant_id, user_id) do nothing',
            [$defaultId, 'productor', $now, $now]
        );

        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
        });
        DB::statement('update users set uuid = gen_random_uuid() where uuid is null');
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->change();
            $table->unique('uuid');
        });

        foreach (self::TABLES as $table => $parent) {
            Schema::table($table, function (Blueprint $t) {
                $t->uuid('uuid')->nullable()->after('id');
                $t->foreignId('tenant_id')->nullable()->after('uuid')->constrained()->restrictOnDelete();
            });

            // Filas antiguas: UUID v4 de PostgreSQL; las nuevas reciben UUIDv7 desde Eloquent.
            DB::statement("update {$table} set uuid = gen_random_uuid() where uuid is null");

            if ($parent === null) {
                DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $defaultId]);
            } else {
                [$parentTable, $fk] = $parent;
                DB::statement(
                    "update {$table} c set tenant_id = p.tenant_id from {$parentTable} p
                     where c.{$fk} = p.id and c.tenant_id is null"
                );
            }

            Schema::table($table, function (Blueprint $t) {
                $t->uuid('uuid')->nullable(false)->change();
                $t->unsignedBigInteger('tenant_id')->nullable(false)->change();
                $t->unique('uuid');
                $t->index('tenant_id');
            });

            // El hijo y su padre comparten empresa, garantizado por la base de datos:
            // clave foránea compuesta (padre_id, tenant_id) -> padre(id, tenant_id).
            if ($parent !== null) {
                [$parentTable, $fk] = $parent;

                if (! Schema::hasIndex($parentTable, ['id', 'tenant_id'], 'unique')) {
                    Schema::table($parentTable, fn (Blueprint $t) => $t->unique(['id', 'tenant_id']));
                }

                Schema::table($table, function (Blueprint $t) use ($parentTable, $fk, $table) {
                    $t->foreign([$fk, 'tenant_id'], "{$table}_{$fk}_same_tenant_fk")
                        ->references(['id', 'tenant_id'])->on($parentTable)
                        ->cascadeOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys(self::TABLES)) as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('tenant_id');
                $t->dropColumn('uuid');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });
    }
};
