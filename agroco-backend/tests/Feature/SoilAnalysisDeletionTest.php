<?php

namespace Tests\Feature;

use App\Models\Lot;
use App\Models\SoilAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SoilAnalysisDeletionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_owner_can_delete_a_soil_analysis(): void
    {
        $user = User::factory()->create();
        $lot = Lot::factory()->for($user)->create();
        $analysis = SoilAnalysis::factory()->for($lot)->create();

        Sanctum::actingAs($user);

        $this->deleteJson("/api/v1/soil-analyses/{$analysis->id}")->assertNoContent();
        $this->assertModelMissing($analysis);
    }

    #[Test]
    public function another_user_cannot_delete_a_soil_analysis(): void
    {
        $lot = Lot::factory()->create();
        $analysis = SoilAnalysis::factory()->for($lot)->create();

        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/v1/soil-analyses/{$analysis->id}")->assertForbidden();
        $this->assertModelExists($analysis);
    }
}
