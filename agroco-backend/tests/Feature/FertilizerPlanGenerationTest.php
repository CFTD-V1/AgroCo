<?php

namespace Tests\Feature;

use App\Models\FertilizerPlan;
use App\Models\Lot;
use App\Models\SoilAnalysis;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FertilizerPlanGenerationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_generates_a_plan_with_signed_download_link(): void
    {
        Mail::fake();
        Storage::fake('public');
        Storage::fake('plans');

        $pdfMock = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdfMock->shouldReceive('output')->andReturn('pdf-content');
        Pdf::shouldReceive('loadView')->andReturn($pdfMock);

        $user = User::factory()->create([
            'email' => null,
            'email_verified_at' => null,
        ]);

        $lot = Lot::factory()->for($user)->create(['crop' => 'arroz', 'area_ha' => 12]);
        $analysis = SoilAnalysis::factory()->for($lot)->create([
            'yield_target_t_ha' => 8,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/soil-analyses/{$analysis->id}/plan/generate");
        $response->assertOk();

        $analysis->refresh();
        $plan = $analysis->plan;

        $this->assertNotNull($plan->download_token);
        $response->assertJsonStructure(['pdf_download', 'plan' => []]);
        $response->assertJsonMissingPath('pdf_path');

        // El PDF es privado: está en el disco 'plans' y nada queda en el público.
        Storage::disk('plans')->assertExists($plan->pdfPath());
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Se entrega por la descarga firmada, sin sesión.
        $download = $this->get($response->json('pdf_download'));
        $download->assertOk();
        $this->assertSame('pdf-content', $download->streamedContent());
        $this->assertStringContainsString('plan_fertilizacion_'.$plan->id.'.pdf', $download->headers->get('Content-Disposition'));

        // Regenerar reemplaza el archivo en vez de acumular copias.
        $this->postJson("/api/v1/soil-analyses/{$analysis->id}/plan/generate")->assertOk();
        $this->assertCount(1, Storage::disk('plans')->allFiles());
    }

    #[Test]
    public function the_migration_moves_public_pdfs_to_the_private_disk(): void
    {
        Storage::fake('public');
        Storage::fake('plans');

        $lot = Lot::factory()->create();
        $analysis = SoilAnalysis::factory()->for($lot)->create();
        $plan = FertilizerPlan::create(['soil_analysis_id' => $analysis->id]);

        $public = Storage::disk('public');
        $public->put("plans/plan_fertilizacion_{$plan->id}_viejo.pdf", 'version-vieja');
        touch($public->path("plans/plan_fertilizacion_{$plan->id}_viejo.pdf"), time() - 3600);
        $public->put("plans/plan_fertilizacion_{$plan->id}_nuevo.pdf", 'version-nueva');
        $public->put('plans/plan_fertilizacion_999999_huerfano.pdf', 'sin-plan');

        $migration = require database_path('migrations/2026_12_04_000400_move_plan_pdfs_to_private_disk.php');
        $migration->up();

        $this->assertSame('version-nueva', Storage::disk('plans')->get($plan->pdfPath()));
        $this->assertCount(1, Storage::disk('plans')->allFiles());
        $this->assertSame([], $public->allFiles());
    }
}
