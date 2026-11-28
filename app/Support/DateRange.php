<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * Khoảng thời gian đang xem + khoảng so sánh (kỳ trước liền kề hoặc cùng kỳ năm trước).
 */
final class DateRange
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $compare = 'previous', // previous | year | none
    ) {}

    public static function fromRequest(Request $request): self
    {
        $preset = $request->string('range', '28d')->toString();
        $compare = in_array($request->get('compare'), ['previous', 'year', 'none'], true)
            ? $request->get('compare') : 'previous';

        if ($preset === 'custom' && $request->filled(['from', 'to'])) {
            try {
                $from = CarbonImmutable::parse($request->get('from'))->startOfDay();
                $to = CarbonImmutable::parse($request->get('to'))->startOfDay();
                if ($from->lte($to) && $from->diffInDays($to) <= 730) {
                    return new self($from, $to, $compare);
                }
            } catch (\Throwable) {
                // rơi về mặc định bên dưới
            }
        }

        return self::preset($preset, $compare);
    }

    public static function preset(string $preset, string $compare = 'previous'): self
    {
        $yesterday = CarbonImmutable::yesterday();

        return match ($preset) {
            '7d' => new self($yesterday->subDays(6), $yesterday, $compare),
            '90d' => new self($yesterday->subDays(89), $yesterday, $compare),
            'this_month' => new self(CarbonImmutable::today()->startOfMonth(), $yesterday->max(CarbonImmutable::today()->startOfMonth()), $compare),
            'last_month' => new self(CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth(), CarbonImmutable::today()->subMonthNoOverflow()->endOfMonth()->startOfDay(), $compare),
            '12m' => new self($yesterday->subMonths(12)->addDay(), $yesterday, $compare),
            default => new self($yesterday->subDays(27), $yesterday, $compare),
        };
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function previous(): ?self
    {
        return match ($this->compare) {
            'none' => null,
            'year' => new self($this->from->subYear(), $this->to->subYear(), 'none'),
            default => new self($this->from->subDays($this->days()), $this->from->subDay(), 'none'),
        };
    }

    /** @return list<string> */
    public function dates(): array
    {
        return array_map(
            fn ($d) => $d->format('Y-m-d'),
            iterator_to_array(CarbonPeriod::create($this->from, $this->to))
        );
    }

    public function fromString(): string
    {
        return $this->from->format('Y-m-d');
    }

    public function toString(): string
    {
        return $this->to->format('Y-m-d');
    }

    public function label(): string
    {
        return $this->from->format('d/m/Y').' – '.$this->to->format('d/m/Y');
    }
}
