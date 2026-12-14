<?php

namespace App\Modules\SeoCheck\Support;

use App\Modules\SeoCheck\Models\SeoCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tạo lượt kiểm tra và chạy từng bước. Dùng chung cho trang công khai (check-seo) và trang quản trị (marketing).
 */
class CheckRunner
{
    public const STEPS = [
        'site' => ['home', 'robots', 'sitemap', 'bots'],
        'article' => ['page', 'robots'],
        'blog' => ['listing', 'posts', 'robots'],
    ];

    public const STEP_LABELS = SiteAudit::STEPS + [
        'page' => 'Đọc bài viết và kiểm tra nội dung',
        'listing' => 'Tìm các bài mới nhất của blog',
        'posts' => 'Kiểm tra từng bài',
    ];

    /** Số bài tối đa kiểm tra ở chế độ blog */
    public const BLOG_POSTS = 5;

    public function __construct(private SafeFetcher $fetcher, private SiteAudit $site, private ArticleAudit $article) {}

    /**
     * Chuẩn hoá link, xác định chế độ (auto → tự nhận diện), dùng lại kết quả trong cache_hours giờ nếu có.
     *
     * @throws UnsafeUrlException
     */
    public function create(string $input, string $mode = 'auto', ?string $ip = null, ?int $userId = null, bool $reuse = true): SeoCheck
    {
        $url = SafeFetcher::normalize($input);
        $this->fetcher->assertAllowed($url);

        if (! array_key_exists($mode, self::STEPS)) {
            $mode = $this->detect($url);
        }
        $target = $mode === 'site' ? SiteAudit::origin($url) : $url;
        $hash = SeoCheck::hashUrl($mode.'|'.$target);

        if ($reuse) {
            $recent = SeoCheck::where('url_hash', $hash)->where('mode', $mode)->where('status', SeoCheck::DONE)
                ->where('created_at', '>=', now()->subHours(config('seocheck.limits.cache_hours')))
                ->latest('id')->first();
            if ($recent) {
                $recent->wasReused = true;

                return $recent;
            }
        }

        $path = (string) parse_url($target, PHP_URL_PATH);
        $query = parse_url($target, PHP_URL_QUERY);

        return SeoCheck::create([
            'uuid' => (string) Str::uuid(),
            'url' => $target,
            'url_hash' => $hash,
            'host' => (string) parse_url($target, PHP_URL_HOST),
            'mode' => $mode,
            'status' => SeoCheck::PENDING,
            'steps' => self::STEPS[$mode],
            'results' => ['steps' => [], 'meta' => ['path' => ($path === '' ? '/' : $path).($query ? '?'.$query : '')]],
            'ip_hash' => $ip ? hash('sha256', $ip.'|'.config('app.key')) : null,
            'user_id' => $userId,
        ]);
    }

    private function detect(string $url): string
    {
        if (PageTypeDetector::detect($url, null) === 'site') {
            return 'site';
        }
        try {
            $res = $this->fetcher->fetch($url, ['user_agent' => config('seocheck.fetch.browser_user_agent'), 'timeout' => 8]);
        } catch (UnsafeUrlException) {
            return 'site';
        }
        if (! $res->ok() || ! $res->isHtml()) {
            return 'article'; // bước "page" sẽ báo lỗi tải trang
        }

        return PageTypeDetector::detect($res->url, new HtmlDoc($res->body, $res->url));
    }

    /**
     * Chạy một bước (có khoá để không chạy trùng). Trả về false nếu một bước khác của lượt này đang chạy.
     */
    public function runStep(SeoCheck $check, string $step): bool
    {
        $lock = Cache::lock("seocheck:{$check->uuid}", 150);
        if (! $lock->get()) {
            return false;
        }

        try {
            $check->refresh();
            if ($check->stepDone($step)) {
                return true;
            }
            $results = $check->results ?? ['steps' => [], 'meta' => []];

            try {
                $out = $this->execute($check, $step, $results['meta'] ?? []);
                $results['steps'][$step] = ['checks' => $out['checks']];
                $results['meta'] = array_merge($results['meta'] ?? [], $out['meta']);
            } catch (UnsafeUrlException $e) {
                $results['steps'][$step] = ['checks' => [Check::make("{$step}_error", Check::INFO, 'Bỏ qua bước này', $e->getMessage())]];
            } catch (Throwable $e) {
                report($e);
                $results['steps'][$step] = ['checks' => [Check::make("{$step}_error", Check::INFO, 'Không chạy được bước này', 'Có lỗi khi kiểm tra ('.(self::STEP_LABELS[$step] ?? $step).'). Bạn có thể kiểm tra lại sau.')]];
            }

            $check->results = $results;
            if ($check->pendingSteps() === []) {
                $check->status = SeoCheck::DONE;
                $score = Scorer::result($check->checks());
                $check->score = $score['score'];
                $results = $check->results;
                $results['meta']['score_raw'] = $score['raw'];
                $results['meta']['score_capped'] = $score['capped'];
                $check->results = $results;
                $check->finished_at = now();
            }
            $check->save();

            return true;
        } finally {
            $lock->release();
        }
    }

    /** @return array{checks: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function execute(SeoCheck $check, string $step, array $meta): array
    {
        @set_time_limit(120);

        return match ($step) {
            'page' => $this->page($check),
            'listing' => $this->listing($check),
            'posts' => $this->posts($meta['posts'] ?? []),
            default => $this->site->run($check, $step, $meta),
        };
    }

    private function page(SeoCheck $check): array
    {
        $out = $this->article->audit($check->url);

        return ['checks' => $out['checks'], 'meta' => ['title' => $out['title'], 'pages' => [['url' => $out['url'], 'title' => $out['title']]]]];
    }

    /** Lấy tối đa BLOG_POSTS bài mới nhất từ trang danh sách. */
    private function listing(SeoCheck $check): array
    {
        $res = $this->fetcher->fetch($check->url, ['user_agent' => config('seocheck.fetch.browser_user_agent')]);
        if (! $res->ok()) {
            return ['checks' => [Check::make('listing', Check::FAIL, 'Không tải được trang blog', $res->status === 0 ? (string) $res->error : "Trang trả về mã lỗi HTTP {$res->status}.")], 'meta' => ['posts' => []]];
        }
        $doc = new HtmlDoc($res->body, $res->url);
        $posts = array_slice($doc->articleLinks(), 0, self::BLOG_POSTS);

        $result = $posts === []
            ? Check::make('listing', Check::WARN, 'Không tìm thấy bài viết trên trang này', 'Không nhận ra link bài viết nào. Có thể danh sách bài được tải bằng JavaScript, nên bot không chạy JavaScript cũng không thấy.', 'Hãy nhập trực tiếp link một bài viết để kiểm tra, hoặc để danh sách bài có sẵn trong HTML.')
            : Check::make('listing', Check::INFO, 'Tìm thấy '.count($posts).' bài để kiểm tra', 'Kiểm tra các bài đầu tiên trên trang danh sách.', items: array_map(fn ($u) => ['label' => $u, 'status' => Check::INFO], $posts));

        return ['checks' => [$result], 'meta' => ['posts' => $posts, 'title' => $doc->title()]];
    }

    /**
     * Kiểm tra từng bài rồi gộp theo tiêu chí: mỗi tiêu chí hiện số bài đạt và bảng từng bài.
     *
     * @param  list<string>  $posts
     */
    private function posts(array $posts): array
    {
        if ($posts === []) {
            return ['checks' => [], 'meta' => []];
        }

        $perCriterion = [];
        $pages = [];
        foreach ($posts as $url) {
            try {
                $out = $this->article->audit($url);
            } catch (UnsafeUrlException) {
                continue;
            }
            $label = $out['title'] ? mb_strimwidth($out['title'], 0, 70, '…') : $url;
            $pages[] = ['url' => $out['url'], 'title' => $out['title']];
            foreach ($out['checks'] as $c) {
                $perCriterion[$c['id']][] = ['label' => $label, 'status' => $c['status'], 'note' => $c['title'], 'check' => $c];
            }
        }

        $checks = [];
        foreach ($perCriterion as $id => $rows) {
            $statuses = array_column($rows, 'status');
            $total = count($rows);
            $passed = count(array_filter($statuses, fn ($s) => $s === Check::PASS));
            $failed = count(array_filter($statuses, fn ($s) => $s === Check::FAIL));
            $scored = count(array_filter($statuses, fn ($s) => $s !== Check::INFO));

            $status = match (true) {
                $scored === 0 => Check::INFO,
                $failed * 2 >= $total => Check::FAIL,
                $passed === $scored => Check::PASS,
                default => Check::WARN,
            };
            // Lấy nội dung của bài có kết quả tệ nhất làm tiêu đề/cách sửa đại diện
            $order = [Check::FAIL => 0, Check::WARN => 1, Check::INFO => 2, Check::PASS => 3];
            usort($rows, fn ($a, $b) => $order[$a['status']] <=> $order[$b['status']]);
            $sample = $rows[0]['check'];

            $checks[] = Check::make($id, $status,
                $status === Check::PASS ? $sample['title'] : $sample['title'].($scored ? " ({$passed}/{$scored} bài đạt)" : ''),
                $status === Check::PASS ? "Cả {$total} bài đều đạt." : "{$passed}/{$scored} bài đạt tiêu chí này. Ví dụ bài chưa đạt: ".$sample['detail'],
                $status === Check::PASS ? null : ($sample['fix'] ?? null),
                items: array_map(fn ($r) => ['label' => $r['label'], 'status' => $r['status'], 'note' => $r['note']], $rows));
        }

        return ['checks' => $checks, 'meta' => ['pages' => $pages]];
    }
}
