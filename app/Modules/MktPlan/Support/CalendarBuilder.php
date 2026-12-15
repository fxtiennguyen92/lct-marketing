<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\Campaign;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Rải lịch đăng cho một tháng bằng code (không dùng AI): số bài theo nhịp từng kênh, ngày giờ đăng,
 * loại bài theo tỷ lệ (Facebook 70/20/10, LinkedIn 4-1-1), tầng phễu, trụ cột, định dạng, khung viết, chiến dịch.
 * AI chỉ điền chủ đề và viết nháp vào các ô đã xếp (ContentWriter).
 */
class CalendarBuilder
{
    /** Thứ tự ưu tiên ngày trong tuần (0 = Chủ nhật) khi chưa có số liệu. */
    private const DAY_ORDER = [
        'facebook' => [2, 4, 6, 1, 3, 5, 0],
        'linkedin' => [2, 3, 4, 1, 5],
        'blog' => [2, 4, 3, 1, 5],
    ];

    private const DEFAULT_HOURS = [
        'facebook' => [20, 12, 19],
        'linkedin' => [8, 12, 17],
        'blog' => [9],
    ];

    private const DAY_NAMES = ['Chủ nhật' => 0, 'Thứ 2' => 1, 'Thứ 3' => 2, 'Thứ 4' => 3, 'Thứ 5' => 4, 'Thứ 6' => 5, 'Thứ 7' => 6];

    /**
     * Nhịp đăng mặc định theo năng lực sản xuất và loại hình. Facebook, LinkedIn: bài/tuần; Blog: bài/tháng.
     *
     * @return array<string, int>
     */
    public static function defaultCadence(Plan $plan): array
    {
        $s = $plan->brief_snapshot ?? [];
        $capacity = $s['capacity'] ?? [];
        $hasWriter = in_array(BriefOptions::CAPACITY['writer'], $capacity, true);
        $hasDesign = in_array(BriefOptions::CAPACITY['design'], $capacity, true);
        $b2b = ($s['business_type'] ?? 'b2c') === 'b2b';
        $out = [];
        foreach ($s['channels'] ?? [] as $c) {
            $out[$c] = match ($c) {
                'facebook' => $hasWriter && $hasDesign ? 4 : 3,
                'linkedin' => $b2b ? 3 : 2,
                'blog' => $hasWriter ? 4 : 2,
                default => 0,
            };
        }

        return $out;
    }

    public static function cadence(Plan $plan): array
    {
        return array_merge(self::defaultCadence($plan), array_intersect_key($plan->generation['cadence'] ?? [], self::defaultCadence($plan)));
    }

    /** Tạo (thay) các bài của một tháng. Bài cũ của tháng đó bị xoá. @return EloquentCollection<int, Post> */
    public function build(Plan $plan, CarbonImmutable $month, ?array $facebookSignals = null): EloquentCollection
    {
        $month = $month->startOfMonth();
        $plan->posts()->whereDate('month', $month->toDateString())->delete();

        $snapshot = $plan->brief_snapshot ?? [];
        $pillars = array_values(array_filter(array_column($snapshot['pillars'] ?? [], 'name'))) ?: [null];
        $video = in_array(BriefOptions::CAPACITY['video'], $snapshot['capacity'] ?? [], true);
        $campaigns = $plan->campaigns()->get();
        $created = new EloquentCollection;

        foreach (self::cadence($plan) as $channel => $perUnit) {
            if ($perUnit < 1) {
                continue;
            }
            $dates = $this->dates($channel, $perUnit, $month, $facebookSignals);
            $n = count($dates);
            $mixes = $this->mixes($channel, $n);
            $formats = $this->formats($channel, $video);
            $valueIndex = 0;
            foreach ($dates as $i => $at) {
                $mix = $mixes[$i];
                $funnel = match ($mix) {
                    'sell' => 'bofu',
                    'share', 'reshare' => 'tofu',
                    default => $valueIndex % 3 === 1 ? 'mofu' : 'tofu',
                };
                $pillar = $mix === 'value' ? $pillars[$valueIndex % count($pillars)] : null;
                if ($mix === 'value') {
                    $valueIndex++;
                }
                $created->push($plan->posts()->create([
                    'campaign_id' => $this->campaignFor($campaigns, $channel, $at, $funnel)?->id,
                    'month' => $month->toDateString(),
                    'channel' => $channel,
                    'publish_at' => $at,
                    'format' => $channel === 'blog' ? 'article' : $formats[$i % count($formats)],
                    'funnel' => $funnel,
                    'mix' => $mix,
                    'pillar' => $pillar,
                    'framework' => ($mix === 'sell' || $funnel === 'mofu') ? 'pas' : 'aida',
                    'sort' => $i,
                ]));
            }
        }

        return $created->sortBy('publish_at')->values();
    }

    /** @return list<CarbonImmutable> */
    private function dates(string $channel, int $perUnit, CarbonImmutable $month, ?array $fb): array
    {
        $days = self::DAY_ORDER[$channel] ?? [2, 4];
        $hours = self::DEFAULT_HOURS[$channel] ?? [9];
        if ($channel === 'facebook' && $fb) {
            $best = array_map(fn ($d) => self::DAY_NAMES[$d] ?? null, $fb['best_days'] ?? []);
            $days = array_values(array_unique(array_merge(array_filter($best, fn ($d) => $d !== null), $days)));
            $hours = array_values(array_unique(array_merge($fb['best_hours'] ?? [], $hours)));
        }

        $out = [];
        if ($channel === 'blog') {
            // Rải đều trong tháng: chia tháng thành $perUnit khoảng, lấy ngày ưu tiên đầu tiên trong mỗi khoảng
            $len = $month->daysInMonth;
            for ($k = 0; $k < $perUnit; $k++) {
                $from = (int) floor($k * $len / $perUnit) + 1;
                $to = (int) floor(($k + 1) * $len / $perUnit);
                $pick = null;
                foreach ($days as $dow) {
                    for ($d = $from; $d <= $to; $d++) {
                        if ($month->setDay($d)->dayOfWeek === $dow) {
                            $pick = $d;
                            break 2;
                        }
                    }
                }
                $out[] = $month->setDay($pick ?? $from)->setTime($hours[0], 0);
            }

            return $out;
        }

        $chosen = array_slice($days, 0, min($perUnit, count($days)));
        sort($chosen);
        $slot = 0;
        for ($d = 1; $d <= $month->daysInMonth; $d++) {
            $date = $month->setDay($d);
            if (in_array($date->dayOfWeek, $chosen, true)) {
                $out[] = $date->setTime($hours[$slot % count($hours)], 0);
                $slot++;
            }
        }

        return $out;
    }

    /** Loại bài theo tỷ lệ: Facebook 70/20/10, LinkedIn 4-1-1, Blog toàn bài giá trị. Rải đều, không dồn. @return list<string> */
    private function mixes(string $channel, int $n): array
    {
        if ($channel === 'blog' || $n === 0) {
            return array_fill(0, $n, 'value');
        }
        if ($channel === 'linkedin') {
            $sell = (int) round($n / 6);
            $other = (int) round($n / 6);
            $kinds = ['sell' => $sell, 'reshare' => $other];
        } else {
            $sell = max($n >= 5 ? 1 : 0, (int) round($n * 0.1));
            $share = (int) round($n * 0.2);
            $kinds = ['sell' => $sell, 'share' => $share];
        }
        $out = array_fill(0, $n, 'value');
        // Đặt các bài không phải "giá trị" cách đều nhau, bài bán hàng ở cuối mỗi nhịp
        $positions = [];
        $special = array_sum($kinds);
        for ($k = 0; $k < $special; $k++) {
            $positions[] = min($n - 1, (int) floor(($k + 1) * $n / ($special + 1)));
        }
        $positions = array_values(array_unique($positions));
        $labels = [];
        foreach ($kinds as $kind => $count) {
            array_push($labels, ...array_fill(0, $count, $kind));
        }
        // Xen kẽ: chia sẻ trước, bán hàng sau
        usort($labels, fn ($a, $b) => ($a === 'sell') <=> ($b === 'sell'));
        foreach ($positions as $k => $pos) {
            if (isset($labels[$k])) {
                $out[$pos] = $labels[$k];
            }
        }

        return $out;
    }

    private function formats(string $channel, bool $video): array
    {
        return match ($channel) {
            'linkedin' => ['text', 'image', 'carousel'],
            'blog' => ['article'],
            default => $video ? ['image', 'carousel', 'video', 'image'] : ['image', 'carousel', 'image', 'text'],
        };
    }

    /** Chiến dịch đang chạy vào ngày đó, trên kênh đó; ưu tiên đúng tầng phễu, Help cho blog. */
    private function campaignFor(Collection $campaigns, string $channel, CarbonImmutable $at, string $funnel): ?Campaign
    {
        $active = $campaigns->filter(fn (Campaign $c) => in_array($channel, $c->channels ?? [], true)
            && $c->start_date <= $at && $c->end_date->endOfDay() >= $at);
        if ($active->isEmpty()) {
            return null;
        }
        if ($channel === 'blog' && ($help = $active->firstWhere('type', 'help'))) {
            return $help;
        }

        return $active->first(fn ($c) => $c->funnel === $funnel && $c->type === 'hero')
            ?? $active->firstWhere('funnel', $funnel)
            ?? $active->firstWhere('type', 'hub')
            ?? $active->first();
    }

    /**
     * Kiểm tra tỷ lệ và trùng chủ đề của một tháng.
     *
     * @return array{mix: array<string, array{target: string, actual: array<string, int>, ok: bool}>, duplicates: list<array{0: int, 1: int}>}
     */
    public static function check(Collection $posts): array
    {
        $mix = [];
        foreach (['facebook' => [70, 20, 10], 'linkedin' => [67, 17, 17]] as $channel => $target) {
            $list = $posts->where('channel', $channel);
            if ($list->isEmpty()) {
                continue;
            }
            $n = $list->count();
            $sell = $list->where('mix', 'sell')->count();
            $value = $list->where('mix', 'value')->count();
            $other = $n - $sell - $value;
            $actual = ['value' => (int) round($value * 100 / $n), 'other' => (int) round($other * 100 / $n), 'sell' => (int) round($sell * 100 / $n)];
            $mix[$channel] = [
                'target' => $channel === 'facebook' ? '70/20/10' : '4-1-1',
                'actual' => $actual,
                // Cho phép lệch: bài bán hàng không vượt quá ~1/5 (Facebook) hoặc 1/4 (LinkedIn), bài giá trị chiếm đa số
                'ok' => $actual['sell'] <= ($channel === 'facebook' ? 20 : 25) && $actual['value'] >= 50,
            ];
        }

        $dups = [];
        $byChannel = $posts->filter(fn ($p) => filled($p->title))->groupBy('channel');
        foreach ($byChannel as $list) {
            $list = $list->values();
            for ($i = 0; $i < $list->count(); $i++) {
                for ($j = $i + 1; $j < $list->count(); $j++) {
                    $a = $list[$i];
                    $b = $list[$j];
                    if (abs($a->publish_at->diffInDays($b->publish_at)) > 14) {
                        continue;
                    }
                    similar_text(self::norm($a->title), self::norm($b->title), $pct);
                    if ($pct >= 80) {
                        $dups[] = [$a->id, $b->id];
                    }
                }
            }
        }

        return ['mix' => $mix, 'duplicates' => $dups];
    }

    private static function norm(string $s): string
    {
        return trim(preg_replace('/[^\p{L}\p{N} ]+/u', '', mb_strtolower($s)));
    }
}
