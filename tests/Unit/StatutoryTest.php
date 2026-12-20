<?php

namespace Tests\Unit;

use App\Support\Statutory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** EPF Third Schedule Part A; PERKESO tables of Act 4 (first category) and Act 800. */
class StatutoryTest extends TestCase
{
    public static function epf(): array
    {
        return [   // wages, employee, employer
            [0, 0, 0], [10, 0, 0], [10.01, 3, 3], [20, 3, 3], [20.01, 5, 6], [30, 5, 6], [100, 11, 13],
            [2980.01, 330, 390], [3000, 330, 390], [3000.01, 333, 393], [5000, 550, 650],
            [5000.01, 561, 612], [5100, 561, 612], [6000, 660, 720], [7000, 770, 840], [20000, 2200, 2400], [20000.01, 2201, 2401],
        ];
    }

    #[DataProvider('epf')]
    public function test_epf(float $wages, float $employee, float $employer): void
    {
        $this->assertEquals([$employee, $employer], Statutory::epf($wages));
    }

    public function test_bonus_over_5000_keeps_the_13_percent(): void
    {
        $this->assertEquals([660, 780], Statutory::epf(6000, 1000));   // usual pay 5,000
        $this->assertEquals([671, 732], Statutory::epf(6100, 1000));   // usual pay 5,100
    }

    public static function socsoSip(): array
    {
        return [   // wages, SOCSO employee, SOCSO employer, EIS
            [0, 0, 0, 0], [0.01, .10, .40, .05], [30, .10, .40, .05], [30.01, .20, .70, .10], [200, .85, 2.95, .35], [1000, 4.75, 16.65, 1.90],
            [2800, 13.75, 48.15, 5.50], [2800.01, 14.25, 49.85, 5.70], [3250, 16.25, 56.85, 6.50], [5000, 24.75, 86.65, 9.90], [5000.01, 25.25, 88.35, 10.10],
            [6000, 29.75, 104.15, 11.90], [7000, 29.75, 104.15, 11.90],
        ];
    }

    #[DataProvider('socsoSip')]
    public function test_socso_and_sip(float $wages, float $employee, float $employer, float $sip): void
    {
        $this->assertEquals([$employee, $employer, $sip, $sip], Statutory::socsoSip($wages));
    }

    public function test_other_rates_keep_the_steps_and_rounding(): void
    {
        $c = ['epf_employee' => 9, 'epf_employer' => 4, 'epf_employer_high' => 4, 'socso_employee' => 1, 'sip_employee' => 0.4, 'sip_employer' => 0] + Statutory::DEFAULTS;
        $this->assertEquals([252, 112], Statutory::epf(2790, 0, $c));          // on 2,800
        $this->assertEquals([459, 204], Statutory::epf(5001, 0, $c));          // on 5,100
        $this->assertEquals([0, 4], Statutory::epf(100, 0, ['epf_employee' => 0, 'epf_employer' => 4] + $c));
        $this->assertEquals([27.5, 48.15, 11, 0], Statutory::socsoSip(2800, $c));   // middle of the step: 2,750
        // Another wage limit.
        $this->assertEquals([24.75, 86.65, 9.9, 9.9], Statutory::socsoSip(9000, ['ceiling' => 5000] + Statutory::DEFAULTS));
        $this->assertEquals([34.75, 121.65, 13.9, 13.9], Statutory::socsoSip(9000, ['ceiling' => 7000] + Statutory::DEFAULTS));
    }

    public function test_table_has_every_step(): void
    {
        $this->assertSame(array_merge([30, 50, 70, 100, 140, 200], range(300, 6000, 100)), array_column(Statutory::BANDS, 0));
    }

    public function test_overtime_has_no_epf_and_bonus_no_socso(): void
    {
        $base = Statutory::amounts(['basic' => 2500, 'commission' => 300]);
        $this->assertEquals(['epf' => 308, 'socso' => 13.75, 'employee_s_p' => 5.5, 'employer_epf' => 364, 'employer_socso' => 48.15, 'employer_s_p' => 5.5], $base);
        $overtime = Statutory::amounts(['basic' => 2500, 'commission' => 300, 'overtime' => 100]);
        $this->assertEquals([308, 14.25], [$overtime['epf'], $overtime['socso']]);
        $bonus = Statutory::amounts(['basic' => 2500, 'commission' => 300, 'extra' => 100]);
        $this->assertEquals([319, 13.75], [$bonus['epf'], $bonus['socso']]);
    }
}
