<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_old_hardcoded_admin_credentials_no_longer_work(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'nombre_completo'     => 'admin1',
            'documento_identidad' => '1234567890',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('users', ['username' => 'admin1']);
        $this->assertDatabaseMissing('users', ['is_admin' => true]);
    }

    #[Test]
    public function the_admin_command_grants_and_revokes_admin_role(): void
    {
        $user = User::factory()->create(['documento_identidad' => '76543219', 'is_admin' => false]);
        $user->createToken('agroco');

        $this->artisan('agroco:admin', ['documento' => '76543219'])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);

        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/v1/admin/summary')->assertOk();

        $this->artisan('agroco:admin', ['documento' => '76543219', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);
        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function the_admin_command_fails_for_unknown_documents(): void
    {
        $this->artisan('agroco:admin', ['documento' => '99999999'])->assertFailed();
    }

    #[Test]
    public function non_admin_users_cannot_access_admin_routes(): void
    {
        Sanctum::actingAs(User::factory()->create(['is_admin' => false]));

        $this->getJson('/api/v1/admin/summary')->assertForbidden();
    }
}
