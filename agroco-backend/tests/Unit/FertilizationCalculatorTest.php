<?php

namespace Tests\Unit;

use App\Models\SoilAnalysis;
use App\Services\FertilizationCalculator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FertilizationCalculatorTest extends TestCase
{
    private function plan(array $attrs): array
    {
        $analysis = new SoilAnalysis;
        $analysis->forceFill(array_merge(['yield_target_t_ha' => 8], $attrs));

        return (new FertilizationCalculator)->buildPlan($analysis);
    }

    #[Test]
    public function it_does_not_recommend_micronutrients_without_lab_data(): void
    {
        $plan = $this->plan(['b_mgkg' => null, 'cu_mgkg' => null, 'fe_mgkg' => null, 'zn_mgkg' => null, 'mn_mgkg' => null]);

        foreach (['borax_11b', 'cuso4_25cu', 'fe_eddha_6fe', 'znso4_suelo', 'mnso4_foliar'] as $product) {
            $this->assertSame(0.0, $plan['products'][$product], "{$product} no debe recomendarse sin dato");
        }
    }

    #[Test]
    public function it_recommends_micronutrients_below_critical_level(): void
    {
        $plan = $this->plan(['b_mgkg' => 0.1, 'cu_mgkg' => 0.2, 'fe_mgkg' => 2]);

        $this->assertSame(18.2, $plan['products']['borax_11b']);
        $this->assertSame(20.0, $plan['products']['cuso4_25cu']);
        $this->assertSame(166.7, $plan['products']['fe_eddha_6fe']);
    }

    #[Test]
    public function it_skips_calcium_and_magnesium_amendments_without_cec(): void
    {
        $plan = $this->plan(['ca_cmol' => 3, 'mg_cmol' => 0.8, 'cec_cmol' => null]);

        foreach (['yeso_agricola', 'cal_agricola', 'kieserita_16mg_13s', 'dolomita'] as $product) {
            $this->assertSame(0.0, $plan['products'][$product]);
        }
    }

    #[Test]
    public function it_skips_a_cation_amendment_when_the_cation_is_missing(): void
    {
        $plan = $this->plan(['ca_cmol' => null, 'mg_cmol' => null, 'cec_cmol' => 15]);

        $this->assertSame(0.0, $plan['products']['yeso_agricola']);
        $this->assertSame(0.0, $plan['products']['kieserita_16mg_13s']);
    }

    #[Test]
    public function it_limes_acid_soils_without_gypsum(): void
    {
        // Meta Ca = 65 % de 10 = 6,5 cmol; déficit 1,5 cmol × 400 = 600 kg Ca/ha → 1500 kg de cal
        $plan = $this->plan(['ph' => 4.8, 'ca_cmol' => 5, 'mg_cmol' => 2, 'cec_cmol' => 10]);

        $this->assertSame('acid', $plan['targets']['ph_class']);
        $this->assertSame(1500.0, $plan['products']['cal_agricola']);
        $this->assertSame(0.0, $plan['products']['dolomita']); // Mg 20 % > meta 10 %
        $this->assertSame(0.0, $plan['products']['yeso_agricola']);
        $this->assertStringContainsString('ácido', $plan['targets']['amendment_notes'][0]);
    }

    #[Test]
    public function it_prefers_dolomite_when_acid_soil_lacks_magnesium_and_caps_liming_total(): void
    {
        // CIC 15: Ca meta 9,75 (déficit 6,75 → 2700 kg Ca); Mg meta 1,5 (déficit 0,7 → 168 kg Mg)
        $plan = $this->plan(['ph' => 5.0, 'ca_cmol' => 3, 'mg_cmol' => 0.8, 'cec_cmol' => 15]);
        $p = $plan['products'];

        $this->assertSame(763.6, $p['dolomita']);                         // 168 / 0,22
        $this->assertSame(1236.4, $p['cal_agricola']);                    // completa el tope de 2000
        $this->assertEqualsWithDelta(2000.0, $p['dolomita'] + $p['cal_agricola'], 0.1);
        $this->assertSame(0.0, $p['yeso_agricola']);
        $this->assertSame(0.0, $p['kieserita_16mg_13s']);                 // la dolomita ya cubrió el Mg
        $this->assertCount(2, $plan['targets']['amendment_notes']);       // encalar + déficit gradual
    }

    #[Test]
    public function liming_is_scheduled_before_sowing_not_at_sowing(): void
    {
        // La nota pide encalar 15-30 días antes de sembrar: el calendario debe decir lo mismo.
        $plan = $this->plan(['ph' => 5.0, 'ca_cmol' => 3, 'mg_cmol' => 0.8, 'cec_cmol' => 15]);
        $split = $plan['split'];

        $this->assertSame(['pre_sowing', 'sowing', 'tillering', 'panicle'], array_keys($split));
        $this->assertSame($plan['products']['cal_agricola'], $split['pre_sowing']['cal_agricola']);
        $this->assertSame($plan['products']['dolomita'], $split['pre_sowing']['dolomita']);
        $this->assertArrayNotHasKey('cal_agricola', $split['sowing']);
        $this->assertArrayNotHasKey('dolomita', $split['sowing']);
    }

    #[Test]
    public function it_uses_gypsum_and_never_lime_on_neutral_or_alkaline_soils(): void
    {
        foreach ([6.5 => 'neutral', 8.2 => 'alkaline'] as $ph => $class) {
            $plan = $this->plan(['ph' => $ph, 'ca_cmol' => 5, 'mg_cmol' => 0.5, 'cec_cmol' => 10]);
            $p = $plan['products'];

            $this->assertSame($class, $plan['targets']['ph_class']);
            $this->assertSame(0.0, $p['cal_agricola'], "pH {$ph}");
            $this->assertSame(0.0, $p['dolomita'], "pH {$ph}");
            $this->assertSame(2000.0, $p['yeso_agricola'], "pH {$ph}");   // 600 kg Ca / 0,233 → tope
            $this->assertSame(500.0, $p['kieserita_16mg_13s'], "pH {$ph}"); // 0,5 cmol × 240 / 0,16 = 750 kg → tope 500
        }
    }

    #[Test]
    public function it_never_limes_without_ph_data(): void
    {
        $plan = $this->plan(['ph' => null, 'ca_cmol' => 5, 'mg_cmol' => 2, 'cec_cmol' => 10]);

        $this->assertNull($plan['targets']['ph_class']);
        $this->assertSame(0.0, $plan['products']['cal_agricola']);
        $this->assertSame(0.0, $plan['products']['dolomita']);
        $this->assertSame(2000.0, $plan['products']['yeso_agricola']);
        $this->assertStringContainsString('Sin dato de pH', $plan['targets']['amendment_notes'][0]);
    }

    #[Test]
    public function it_adds_no_amendment_notes_when_calcium_and_magnesium_are_adequate(): void
    {
        $plan = $this->plan(['ph' => 6.0, 'ca_cmol' => 8, 'mg_cmol' => 2, 'cec_cmol' => 10]);

        $this->assertSame([], $plan['targets']['amendment_notes']);
    }

    #[Test]
    public function it_returns_organic_matter_recommendation_from_mo_percent(): void
    {
        $low = $this->plan(['mo_percent' => 1.8]);
        $ok = $this->plan(['mo_percent' => 3.5]);
        $none = $this->plan(['mo_percent' => null]);

        $this->assertStringContainsString('compost', $low['targets']['organic_matter_recommendation']);
        $this->assertStringContainsString('adecuada', $ok['targets']['organic_matter_recommendation']);
        $this->assertNull($none['targets']['organic_matter_recommendation']);
    }
}
