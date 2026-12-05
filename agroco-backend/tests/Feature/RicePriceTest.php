<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Market\RicePriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * El precio del arroz solo puede venir de una fuente real: nunca se inventa.
 */
class RicePriceTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = 'https://precios.example.org/arroz';

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create());
    }

    #[Test]
    public function without_a_configured_source_there_is_no_price(): void
    {
        config(['services.rice_price.url' => null]);

        $this->getJson('/api/v1/market/rice')->assertOk()->assertExactJson([
            'available' => false, 'price' => null, 'unit' => 'COP/ton', 'source' => null, 'observed_at' => null,
        ]);
        $this->getJson('/api/v1/market/rice/history')->assertOk()->assertJsonPath('history', []);
    }

    #[Test]
    public function it_reports_the_real_price_with_its_source_and_date(): void
    {
        config(['services.rice_price.url' => self::SOURCE]);
        Http::fake([self::SOURCE => Http::response('<td>Arroz paddy verde</td><td>$ 1.845.000 por tonelada</td>')]);

        $this->getJson('/api/v1/market/rice')->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('price', 1845000)
            ->assertJsonPath('source', 'precios.example.org')
            ->assertJsonStructure(['observed_at']);

        $this->getJson('/api/v1/market/rice/history')->assertOk()
            ->assertJsonCount(1, 'history')
            ->assertJsonPath('history.0.price', 1845000);
    }

    #[Test]
    public function when_the_source_fails_it_keeps_the_last_real_observation_with_its_original_date(): void
    {
        config(['services.rice_price.url' => self::SOURCE]);
        Http::fakeSequence(self::SOURCE)
            ->push('Arroz: $ 1.845.000 por tonelada')
            ->push('error', 500);

        $first = $this->getJson('/api/v1/market/rice')->json();
        cache()->forget('market.rice.v2.current'); // vence la caché de una hora
        $this->travel(2)->days();

        $second = $this->getJson('/api/v1/market/rice')->assertOk()->json();

        $this->assertSame(1845000, $second['price']);
        $this->assertSame($first['observed_at'], $second['observed_at'], 'debe decir de cuándo es el dato');
        $this->assertCount(1, app(RicePriceService::class)->history(60), 'una falla no agrega puntos');
    }

    #[Test]
    public function a_source_that_never_answered_gives_no_price_rather_than_an_invented_one(): void
    {
        config(['services.rice_price.url' => self::SOURCE]);
        Http::fake([self::SOURCE => Http::response('sin cifras', 200)]);

        $this->getJson('/api/v1/market/rice')->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('price', null);
    }

    #[Test]
    public function the_extractor_converts_units_and_ignores_implausible_numbers(): void
    {
        $this->assertSame(1_850_000, RicePriceService::extractPrice('Arroz $ 1.850 por kg'));
        $this->assertSame(1_840_000, RicePriceService::extractPrice('Arroz $ 230.000 la carga'));
        $this->assertNull(RicePriceService::extractPrice('Visitantes: 12.000.000.000 en 2026'));
        $this->assertSame(1_900_000, RicePriceService::extractPrice('Teléfono 123.456 · arroz 1.900.000 por tonelada'));
    }
}
