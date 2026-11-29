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
    public const PRESETS = ['7d' => '7 ngày', '1m' => '1 tháng', '3m' => '3 tháng', '6m' => '6 tháng', '1y' => '1 năm'];

    public const GROUPS = ['day' => 'Ngày', 'week' => 'Tuần', 'month' => 'Tháng'];

    public readonly string $group;

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $compare = 'previous', // previous | year | none
        ?string $group = null,                        // day | week | month, null = tự chọn theo độ dài
    ) {
        $this->group = isset(self::GROUPS[$group]) ? $group : self::autoGroup((int) $from->diffInDays($to) + 1);
    }

    /** Nhóm mặc định: ngắn xem theo ngày, dài xem theo tuần/tháng cho dễ đọc. */
    public static function autoGroup(int $days): string
    {
        return match (true) {
            $days <= 62 => 'day',
            $days <= 200 => 'week',
            default => 'month',
        };
    }

    public static function fromRequest(Request $request): self
    {
        $preset = $request->string('range', '1m')->toString();
        $compare = in_array($request->get('compare'), ['previous', 'year', 'none'], true)
            ? $request->get('compare') : 'previous';
        $group = $request->get('group');

        if ($preset === 'custom' && $request->filled(['from', 'to'])) {
            try {
                $from = CarbonImmutable::parse($request->get('from'))->startOfDay();
                $to = CarbonImmutable::parse($request->get('to'))->startOfDay();
                if ($from->lte($to) && $from->diffInDays($to) <= 730) {
                    return new self($from, $to, $compare, $group);
                }
            } catch (\Throwable) {
                // rơi về mặc định bên dưới
            }
        }

        return self::preset($preset, $compare, $group);
    }

    public static function preset(string $preset, string $compare = 'previous', ?string $group = null): self
    {
        $y = CarbonImmutable::yesterday();

        return match ($preset) {
            '7d' => new self($y->subDays(6), $y, $compare, $group),
            '3m', '90d' => new self($y->subMonthsNoOverflow(3)->addDay(), $y, $compare, $group),
            '6m' => new self($y->subMonthsNoOverflow(6)->addDay(), $y, $compare, $group),
            '1y', '12m' => new self($y->subYear()->addDay(), $y, $compare, $group),
            '28d' => new self($y->subDays(27), $y, $compare, $group),
            'this_month' => new self(CarbonImmutable::today()->startOfMonth(), $y->max(CarbonImmutable::today()->startOfMonth()), $compare, $group),
            'last_month' => new self(CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth(), CarbonImmutable::today()->subMonthNoOverflow()->endOfMonth()->startOfDay(), $compare, $group),
            default => new self($y->subMonthNoOverflow()->addDay(), $y, $compare, $group), // 1 tháng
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
            'year' => new self($this->from->subYear(), $this->to->subYear(), 'none', $this->group),
            default => new self($this->from->subDays($this->days()), $this->from->subDay(), 'none', $this->group),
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
