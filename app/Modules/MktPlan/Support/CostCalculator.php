<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\AdBenchmark;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use App\Modules\MktPlan\Models\RateCard;

/**
 * Chi phí kế hoạch, tính hoàn toàn bằng code từ bảng đơn giá và benchmark (AI không đưa số).
 *
 * Sản xuất: tháng đã có lịch thì đếm bài thật; tháng chưa có lịch thì ước theo nhịp đăng.
 *   + phí quản lý kênh × số kênh mạng xã hội × số tháng.
 * Quảng cáo:
 *   Cố định  ngân sách tháng − sản xuất (mức trung bình) = tiền quảng cáo, chia theo kênh và phễu
 *            (Nhận biết 50% / Cân nhắc 30% / Chuyển đổi 20%), ước kết quả theo CPM, CPC, CPL.
 *   Ước tính từng chiến dịch: có lead mục tiêu → lead × CPL; không thì ngân sách Quản lý nhập cho chiến dịch.
 * Kết quả luôn là khoảng thấp – cao (giá thấp – cao, benchmark thấp – cao).
 */
class CostCalculator
{
    public const FUNNEL_SPLIT = ['awareness' => 0.5, 'traffic' => 0.3, 'leads' => 0.2];

    private array $rates;

    private array $benchmarks;

    public function __construct()
    {
        $this->rates = RateCard::all()->keyBy('code')->all();
        $this->benchmarks = AdBenchmark::where('industry', '')->get()->keyBy(fn ($b) => "{$b->channel}.{$b->objective}")->all();
    }

    public function for(Plan $plan): array
    {
        $warnings = [];
        $cadence = CalendarBuilder::cadence($plan);
        $months = [];
        $missingRates = [];

        $postsByMonth = $plan->posts()->get()->groupBy(fn (Post $p) => $p->month->format('Y-m'));
        foreach ($plan->monthList() as $m) {
            $key = $m->format('Y-m');
            $counts = [];
            $fromCalendar = isset($postsByMonth[$key]);
            if ($fromCalendar) {
                foreach ($postsByMonth[$key] as $p) {
                    $code = $p->rateCode();
                    if ($code) {
                        $counts[$code] = ($counts[$code] ?? 0) + 1;
                    }
                }
            } else {
                foreach ($this->projected($cadence, $plan, $m) as $code => $n) {
                    $counts[$code] = ($counts[$code] ?? 0) + $n;
                }
            }
            $social = count(array_intersect(array_keys($cadence), ['facebook', 'linkedin', 'blog']));
            if ($social) {
                $counts['channel_mgmt'] = $social;
            }
            [$low, $high, $lines] = $this->price($counts, $missingRates);
            $months[$key] = ['label' => $m->format('m/Y'), 'from_calendar' => $fromCalendar, 'low' => $low, 'high' => $high, 'lines' => $lines];
        }
        if ($missingRates) {
            $warnings[] = 'Chưa có đơn giá cho: '.implode(', ', array_unique($missingRates)).'. Chi phí sản xuất đang thiếu phần này (Cài đặt → Plan Marketing).';
        }

        $production = ['low' => array_sum(array_column($months, 'low')), 'high' => array_sum(array_column($months, 'high'))];
        $ads = $plan->budget_mode === 'fixed' ? $this->fixedAds($plan, $months, $warnings) : $this->estimatedAds($plan, $warnings);

        return [
            'months' => $months,
            'production' => $production,
            'ads' => $ads,
            'total' => ['low' => $production['low'] + $ads['total']['low'], 'high' => $production['high'] + $ads['total']['high']],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** Số bài ước theo nhịp đăng cho tháng chưa có lịch. */
    private function projected(array $cadence, Plan $plan, $month): array
    {
        $video = in_array(BriefOptions::CAPACITY['video'], $plan->brief_snapshot['capacity'] ?? [], true);
        $weeks = $month->daysInMonth / 7;
        $out = [];
        foreach ($cadence as $channel => $n) {
            if ($channel === 'blog') {
                $out['blog_post'] = ($out['blog_post'] ?? 0) + $n;
            } elseif ($channel === 'linkedin') {
                $out['li_post'] = ($out['li_post'] ?? 0) + (int) round($n * $weeks);
            } elseif ($channel === 'facebook') {
                $total = (int) round($n * $weeks);
                // Cùng tỷ lệ định dạng như CalendarBuilder
                $cycle = $video ? ['fb_image', 'fb_carousel', 'fb_video', 'fb_image'] : ['fb_image', 'fb_carousel', 'fb_image', 'fb_image'];
                for ($i = 0; $i < $total; $i++) {
                    $out[$cycle[$i % 4]] = ($out[$cycle[$i % 4]] ?? 0) + 1;
                }
            }
        }

        return $out;
    }

    private function price(array $counts, array &$missing): array
    {
        $low = $high = 0;
        $lines = [];
        foreach ($counts as $code => $n) {
            $rate = $this->rates[$code] ?? null;
            if (! $rate || ! $rate->isPriced()) {
                $missing[] = $rate?->name ?? $code;
                $lines[] = ['name' => $rate?->name ?? $code, 'qty' => $n, 'unit' => $rate?->unit, 'low' => null, 'high' => null];

                continue;
            }
            $low += $n * $rate->price_low;
            $high += $n * $rate->price_high;
            $lines[] = ['name' => $rate->name, 'qty' => $n, 'unit' => $rate->unit, 'low' => $n * $rate->price_low, 'high' => $n * $rate->price_high];
        }

        return [$low, $high, $lines];
    }

    private function bench(string $channel, string $objective): ?AdBenchmark
    {
        $b = $this->benchmarks["{$channel}.{$objective}"] ?? null;

        return $b && $b->isFilled() ? $b : null;
    }

    private function adChannels(Plan $plan): array
    {
        $channels = array_values(array_intersect(['facebook', 'linkedin'], $plan->brief_snapshot['channels'] ?? []));
        if (count($channels) < 2) {
            return array_fill_keys($channels, 1.0);
        }

        return ($plan->brief_snapshot['business_type'] ?? 'b2c') === 'b2b' ? ['facebook' => 0.4, 'linkedin' => 0.6] : ['facebook' => 0.7, 'linkedin' => 0.3];
    }

    private function fixedAds(Plan $plan, array $months, array &$warnings): array
    {
        $budget = (int) $plan->monthly_budget;
        $rows = [];
        $total = ['low' => 0, 'high' => 0];
        if ($budget <= 0) {
            $warnings[] = 'Chưa nhập ngân sách tháng cho chế độ Cố định.';

            return ['mode' => 'fixed', 'rows' => [], 'monthly' => 0, 'total' => $total];
        }
        $prodMid = array_sum(array_map(fn ($m) => ($m['low'] + $m['high']) / 2, $months)) / max(1, count($months));
        $monthly = (int) max(0, $budget - $prodMid);
        if ($monthly === 0) {
            $warnings[] = 'Ngân sách tháng không đủ cho chi phí sản xuất nội dung, không còn tiền cho quảng cáo. Giảm nhịp đăng hoặc tăng ngân sách.';
        }
        $n = $plan->months;
        foreach ($this->adChannels($plan) as $channel => $share) {
            foreach (self::FUNNEL_SPLIT as $objective => $split) {
                $amount = (int) round($monthly * $share * $split);
                $rows[] = $this->result($channel, $objective, $amount * $n, $warnings) + ['monthly' => $amount];
            }
        }
        $total = ['low' => $monthly * $n, 'high' => $monthly * $n];

        return ['mode' => 'fixed', 'rows' => $rows, 'monthly' => $monthly, 'total' => $total];
    }

    private function estimatedAds(Plan $plan, array &$warnings): array
    {
        $rows = [];
        $total = ['low' => 0, 'high' => 0];
        $noBudget = [];
        foreach ($plan->campaigns()->get() as $c) {
            $channels = array_values(array_intersect(array_keys($this->adChannels($plan)), $c->channels ?? []));
            if (! $channels) {
                continue;
            }
            if ($c->lead_target && $c->ad_objective === 'leads') {
                $low = $high = 0;
                $ok = false;
                foreach ($channels as $ch) {
                    $b = $this->bench($ch, 'leads');
                    if ($b && $b->cpl_low !== null && $b->cpl_high !== null) {
                        $share = $c->lead_target / count($channels);
                        $low += (int) round($share * $b->cpl_low);
                        $high += (int) round($share * $b->cpl_high);
                        $ok = true;
                    }
                }
                if (! $ok) {
                    $warnings[] = "Chiến dịch \"{$c->name}\": chưa có benchmark CPL để tính từ {$c->lead_target} lead mục tiêu.";

                    continue;
                }
                $rows[] = ['campaign' => $c->name, 'basis' => number_format($c->lead_target, 0, ',', '.').' lead × CPL', 'low' => $low, 'high' => $high];
                $total['low'] += $low;
                $total['high'] += $high;
            } elseif ($c->ad_budget) {
                $r = $this->result($channels[0], $c->ad_objective ?: 'awareness', (int) $c->ad_budget, $warnings);
                $rows[] = ['campaign' => $c->name, 'basis' => 'Ngân sách nhập tay', 'low' => (int) $c->ad_budget, 'high' => (int) $c->ad_budget, 'estimate' => $r['estimate'] ?? null];
                $total['low'] += $c->ad_budget;
                $total['high'] += $c->ad_budget;
            } elseif ($c->type === 'hero') {
                $noBudget[] = $c->name;
            }
        }
        if ($noBudget) {
            $warnings[] = 'Chiến dịch Hero chưa có ngân sách quảng cáo: '.implode(', ', $noBudget).'. Nhập ngân sách hoặc lead mục tiêu ở tab Chiến dịch.';
        }

        return ['mode' => 'estimate', 'rows' => $rows, 'total' => $total];
    }

    /** Ước kết quả quảng cáo cho một khoản tiền theo benchmark (giá thấp → kết quả cao). */
    private function result(string $channel, string $objective, int $amount, array &$warnings): array
    {
        $b = $this->bench($channel, $objective);
        $metric = match ($objective) {
            'awareness' => ['cpm', 'Lượt hiển thị', 1000],
            'leads' => ['cpl', 'Lead', 1],
            default => ['cpc', 'Click', 1],
        };
        $row = ['channel' => $channel, 'objective' => $objective, 'amount' => $amount, 'metric' => $metric[1], 'estimate' => null];
        if (! $b) {
            $warnings[] = 'Chưa có benchmark '.(Pricing::CHANNELS[$channel] ?? $channel).' · '.(Pricing::OBJECTIVES[$objective] ?? $objective).'.';

            return $row;
        }
        [$col, , $mult] = $metric;
        $hi = $b->{"{$col}_low"};
        $lo = $b->{"{$col}_high"};
        if ($hi && $lo) {
            $row['estimate'] = ['low' => (int) floor($amount / $lo * $mult), 'high' => (int) floor($amount / $hi * $mult)];
        }

        return $row;
    }
}
