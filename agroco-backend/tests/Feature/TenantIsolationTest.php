<?php

namespace Tests\Feature;

use App\Models\FertilizerPlan;
use App\Models\Lot;
use App\Models\Membership;
use App\Models\SoilAnalysis;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CrossTenantReferenceException;
use App\Tenancy\MissingTenantException;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantImmutableException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Multiempresa (ADR-002): ningún dato de una empresa es visible ni modificable desde otra.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $userA;

    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create(['name' => 'Molino A']);
        $this->tenantB = Tenant::factory()->create(['name' => 'Distribuidor B']);
        $this->userA = User::factory()->inTenant($this->tenantA)->create();
        $this->userB = User::factory()->inTenant($this->tenantB)->create();
    }

    // ---------- API ----------

    #[Test]
    public function a_lot_created_through_the_api_belongs_to_the_users_tenant(): void
    {
        Sanctum::actingAs($this->userA);

        $this->postJson('/api/v1/lots', ['name' => 'Lote norte', 'area_ha' => 4, 'crop' => 'arroz'])
            ->assertCreated();

        $lot = Lot::withoutGlobalScopes()->where('name', 'Lote norte')->sole();
        $this->assertSame($this->tenantA->id, $lot->tenant_id);
        $this->assertTrue(Str::isUuid($lot->uuid));
    }

    #[Test]
    public function a_user_cannot_see_or_touch_another_tenants_lot(): void
    {
        $lotB = Lot::factory()->for($this->userB)->create();

        Sanctum::actingAs($this->userA);

        $this->getJson('/api/v1/lots')->assertOk()->assertJsonMissing(['id' => $lotB->id]);
        // 404 y no 403: desde otra empresa el lote simplemente no existe.
        $this->getJson("/api/v1/lots/{$lotB->id}")->assertNotFound();
        $this->putJson("/api/v1/lots/{$lotB->id}", ['name' => 'robado'])->assertNotFound();
        $this->deleteJson("/api/v1/lots/{$lotB->id}")->assertNotFound();
        $this->postJson("/api/v1/lots/{$lotB->id}/soil-analyses", ['yield_target_t_ha' => 6])->assertNotFound();

        $this->assertModelExists($lotB);
    }

    #[Test]
    public function a_user_without_membership_is_rejected(): void
    {
        $orphan = User::factory()->create();
        $orphan->memberships()->delete();

        Sanctum::actingAs($orphan);

        $this->getJson('/api/v1/lots')->assertForbidden();
    }

    #[Test]
    public function a_suspended_tenant_is_rejected(): void
    {
        $this->tenantA->update(['status' => Tenant::STATUS_SUSPENDED]);

        Sanctum::actingAs($this->userA);

        $this->getJson('/api/v1/lots')->assertForbidden();
    }

    #[Test]
    public function the_tenant_header_selects_among_the_users_memberships_only(): void
    {
        $this->userA->joinTenant($this->tenantB);
        Lot::factory()->for($this->userA)->create(['tenant_id' => $this->tenantB->id, 'name' => 'En B']);

        Sanctum::actingAs($this->userA);

        $this->getJson('/api/v1/lots', ['X-Tenant' => $this->tenantB->uuid])
            ->assertOk()->assertJsonFragment(['nombre' => 'En B']);
        $this->getJson('/api/v1/lots', ['X-Tenant' => $this->tenantA->uuid])
            ->assertOk()->assertJsonMissing(['nombre' => 'En B']);

        $foreign = Tenant::factory()->create();
        $this->getJson('/api/v1/lots', ['X-Tenant' => $foreign->uuid])->assertForbidden();
    }

    #[Test]
    public function registration_places_the_user_in_the_default_tenant(): void
    {
        $this->postJson('/api/v1/register', [
            'nombre_completo' => 'Persona De Prueba Registro',
            'documento_identidad' => '900000001',
            'ocupacion' => 'Agricultor',
        ])->assertCreated();

        $user = User::where('documento_identidad', '900000001')->sole();
        $this->assertTrue(
            Membership::where('user_id', $user->id)->where('tenant_id', Tenant::default()->id)->exists()
        );
    }

    #[Test]
    public function the_platform_operator_sees_every_tenant(): void
    {
        Lot::factory()->for($this->userA)->create();
        Lot::factory()->for($this->userB)->create();
        SoilAnalysis::factory()->for(Lot::factory()->for($this->userA))->create();
        SoilAnalysis::factory()->for(Lot::factory()->for($this->userB))->create();

        $admin = User::factory()->inTenant($this->tenantA)->create(['is_admin' => true]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/summary')->assertOk()->assertJsonPath('totals.soil_analyses', 2);
    }

    #[Test]
    public function the_signed_download_works_without_a_session(): void
    {
        $lot = Lot::factory()->for($this->userB)->create();
        $analysis = SoilAnalysis::factory()->for($lot)->create();
        $plan = FertilizerPlan::create(['soil_analysis_id' => $analysis->id, 'download_token' => 'tok-123']);

        $url = URL::temporarySignedRoute('fert-plans.download', now()->addMinutes(5), [
            'plan' => $plan->id, 'token' => 'tok-123',
        ]);

        // Sin archivo generado responde 404 de archivo, no 404 de modelo: el plan se encontró.
        $this->getJson($url)->assertNotFound()->assertJsonPath('message', 'Archivo no encontrado.');
        // Cambiar el token rompe la firma del enlace.
        $this->getJson(str_replace('tok-123', 'otro', $url))->assertForbidden();
    }

    // ---------- Invariantes del modelo ----------

    #[Test]
    public function children_inherit_the_tenant_of_their_parent(): void
    {
        $lot = Lot::factory()->for($this->userB)->create();
        $analysis = SoilAnalysis::factory()->for($lot)->create();
        $plan = FertilizerPlan::create(['soil_analysis_id' => $analysis->id]);

        $this->assertSame($this->tenantB->id, $analysis->tenant_id);
        $this->assertSame($this->tenantB->id, $plan->tenant_id);
    }

    #[Test]
    public function a_child_cannot_hang_from_another_tenants_parent(): void
    {
        $lotB = Lot::factory()->for($this->userB)->create();

        $this->expectException(CrossTenantReferenceException::class);

        app(TenantContext::class)->runAs($this->tenantA, fn () => SoilAnalysis::factory()->create(['lot_id' => $lotB->id]));
    }

    #[Test]
    public function the_database_rejects_a_child_in_another_tenant_than_its_parent(): void
    {
        $lotB = Lot::factory()->for($this->userB)->create();

        $this->expectException(QueryException::class);

        // Saltándose Eloquent: la clave foránea compuesta lo impide igual.
        DB::table('soil_analyses')->insert([
            'uuid' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantA->id,
            'lot_id' => $lotB->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function a_record_never_changes_tenant(): void
    {
        $lot = Lot::factory()->for($this->userA)->create();

        $this->expectException(TenantImmutableException::class);

        $lot->tenant_id = $this->tenantB->id;
        $lot->save();
    }

    #[Test]
    public function a_record_cannot_be_created_without_a_tenant(): void
    {
        $this->expectException(MissingTenantException::class);

        (new Lot(['name' => 'Huérfano', 'area_ha' => 1, 'crop' => 'arroz', 'user_id' => $this->userA->id]))->save();
    }

    // ---------- Seguridad a nivel de fila (PostgreSQL) ----------

    #[Test]
    public function row_level_security_isolates_tenants_even_without_application_filters(): void
    {
        Lot::factory()->for($this->userA)->count(2)->create();
        Lot::factory()->for($this->userB)->count(3)->create();

        // Superusuarios ignoran RLS: se prueba con un rol sin privilegios, como en producción.
        DB::statement('create role agroco_rls_probe nologin');
        DB::statement('grant select, insert on lots to agroco_rls_probe');
        DB::statement('grant usage on sequence lots_id_seq to agroco_rls_probe');
        DB::statement('set role agroco_rls_probe');

        try {
            $count = fn () => DB::selectOne('select count(*) as n from lots')->n;

            DB::select("select set_config('app.tenant_id', '', false), set_config('app.bypass_tenancy', 'off', false)");
            $this->assertSame(0, $count(), 'sin empresa fijada no se ve nada (falla cerrado)');

            DB::select("select set_config('app.tenant_id', ?, false)", [(string) $this->tenantA->id]);
            $this->assertSame(2, $count());

            DB::select("select set_config('app.tenant_id', ?, false)", [(string) $this->tenantB->id]);
            $this->assertSame(3, $count());

            DB::select("select set_config('app.bypass_tenancy', 'on', false)");
            $this->assertSame(5, $count());
            DB::select("select set_config('app.bypass_tenancy', 'off', false)");

            // Con empresa B fijada no se puede escribir una fila de la empresa A.
            DB::statement('savepoint rls_insert');
            try {
                DB::table('lots')->insert([
                    'uuid' => (string) Str::uuid7(),
                    'tenant_id' => $this->tenantA->id,
                    'user_id' => $this->userA->id,
                    'name' => 'intruso', 'area_ha' => 1, 'crop' => 'arroz',
                ]);
                $this->fail('RLS debió rechazar la fila de otra empresa');
            } catch (QueryException $e) {
                DB::statement('rollback to savepoint rls_insert');
                $this->assertStringContainsString('row-level security', $e->getMessage());
            }
        } finally {
            DB::statement('reset role');
        }
    }
}
