<?php

namespace Tests\Unit;

use App\Support\DateRange;
use App\Support\MetricRepository;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class DateRangeTest extends TestCase
{
    public function test_previous_period_has_same_length_and_ends_before(): void
    {
        $range = new DateRange(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-28'));
        $prev = $range->previous();

        $this->assertSame(28, $range->days());
        $this->assertSame('2026-10-04', $prev->fromString());
        $this->assertSame('2026-10-31', $prev->toString());
    }

    public function test_year_comparison(): void
    {
        $range = new DateRange(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-28'), 'year');

        $this->assertSame('2025-11-01', $range->previous()->fromString());
        $this->assertNull((new DateRange(CarbonImmutable::today(), CarbonImmutable::today(), 'none'))->previous());
    }

    public function test_delta(): void
    {
        $this->assertSame(25.0, MetricRepository::delta(125, 100));
        $this->assertSame(-50.0, MetricRepository::delta(50, 100));
        $this->assertNull(MetricRepository::delta(10, 0));
        $this->assertNull(MetricRepository::delta(null, 10));
    }
}
