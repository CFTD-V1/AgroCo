<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use App\Models\Lot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SoilAnalysisValidationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_rejects_soil_analysis_with_values_out_of_range(): void
    {
        $user = User::factory()->create();
        $lot = Lot::factory()->for($user)->create(['area_ha' => 10, 'crop' => 'arroz']);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/lots/{$lot->id}/soil-analyses", [
            'yield_target_t_ha' => 8,
            'p_mgkg'            => 500,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('p_mgkg');
    }

    #[Test]
    public function it_persists_physicochemical_properties(): void
    {
        $user = User::factory()->create();
        $lot = Lot::factory()->for($user)->create(['area_ha' => 10, 'crop' => 'arroz']);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/lots/{$lot->id}/soil-analyses", [
            'yield_target_t_ha' => 8,
            'ph'                => 5.4,
            'cec_cmol'          => 15,
            'mo_percent'        => 1.8,
            'ec_dS_m'           => 0.35,
            'na_cmol'           => 0.12,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.ph', 5.4);
        $response->assertJsonPath('data.cic_cmol', 15);
        $response->assertJsonPath('data.materia_organica_pct', 1.8);

        $this->assertDatabaseHas('soil_analyses', [
            'lot_id'     => $lot->id,
            'ph'         => 5.4,
            'cec_cmol'   => 15,
            'mo_percent' => 1.8,
            'ec_dS_m'    => 0.35,
            'na_cmol'    => 0.12,
        ]);
    }

    #[Test]
    public function it_rejects_physicochemical_values_out_of_range(): void
    {
        $user = User::factory()->create();
        $lot = Lot::factory()->for($user)->create(['area_ha' => 10, 'crop' => 'arroz']);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/lots/{$lot->id}/soil-analyses", [
            'yield_target_t_ha' => 8,
            'ph'                => 14,
            'cec_cmol'          => 0,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['ph', 'cec_cmol']);
    }

    #[Test]
    public function it_limits_the_number_of_analyses_per_lot(): void
    {
        $user = User::factory()->create();
        $lot = Lot::factory()->for($user)->create(['area_ha' => 10, 'crop' => 'arroz']);

        Sanctum::actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/v1/lots/{$lot->id}/soil-analyses", [
                'yield_target_t_ha' => 8,
            ]);
        }

        $response = $this->postJson("/api/v1/lots/{$lot->id}/soil-analyses", [
            'yield_target_t_ha' => 8,
        ]);

        $response->assertStatus(422);
    }
}

