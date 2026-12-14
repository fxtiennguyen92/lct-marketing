<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SeoCheck\Models\SeoCheck;
use App\Modules\SeoCheck\Support\Check;
use App\Modules\SeoCheck\Support\SafeFetcher;
use App\Modules\SeoCheck\Support\Scorer;
use App\Modules\SeoCheck\Support\SiteAudit;
use App\Modules\SeoCheck\Support\UnsafeUrlException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Trang công khai của check-seo: nhập link → tạo lượt kiểm tra → trình duyệt gọi lần lượt từng bước → trang kết quả.
 * Mỗi bước là một request riêng để không vượt giới hạn thời gian PHP trên hosting chia sẻ.
 */
class PublicCheckController extends Controller
{
    public function home(): View
    {
        return view('seocheck::home');
    }

    public function store(Request $request, SafeFetcher $fetcher): RedirectResponse
    {
        $request->validate(['url' => ['required', 'string', 'max:2000']], ['url.required' => 'Hãy nhập địa chỉ website.']);

        try {
            $url = SafeFetcher::normalize($request->string('url'));
            $fetcher->assertAllowed($url);
        } catch (UnsafeUrlException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }

        // Chế độ Website: kiểm tra theo gốc tên miền
        $mode = 'site';
        $target = SiteAudit::origin($url);
        $hash = SeoCheck::hashUrl($mode.'|'.$target);

        $recent = SeoCheck::where('url_hash', $hash)->where('mode', $mode)->where('status', SeoCheck::DONE)
            ->where('created_at', '>=', now()->subHours(config('seocheck.limits.cache_hours')))
            ->latest('id')->first();
        if ($recent) {
            return redirect()->route('seocheck.public.show', $recent)->with('reused', true);
        }

        $check = SeoCheck::create([
            'uuid' => (string) Str::uuid(),
            'url' => $target,
            'url_hash' => $hash,
            'host' => (string) parse_url($target, PHP_URL_HOST),
            'mode' => $mode,
            'status' => SeoCheck::PENDING,
            'steps' => array_keys(SiteAudit::STEPS),
            'results' => ['steps' => [], 'meta' => []],
            'ip_hash' => hash('sha256', $request->ip().'|'.config('app.key')),
        ]);

        return redirect()->route('seocheck.public.show', $check);
    }

    public function step(SeoCheck $check, string $step, SiteAudit $audit): JsonResponse
    {
        abort_unless(in_array($step, $check->steps, true), 404);

        if ($check->stepDone($step)) {
            return response()->json(['done' => $check->isDone()]);
        }

        $lock = Cache::lock("seocheck:{$check->uuid}", 150);
        if (! $lock->get()) {
            return response()->json(['busy' => true], 409);
        }

        try {
            $check->refresh();
            if (! $check->stepDone($step)) {
                $this->runStep($check, $step, $audit);
            }
        } finally {
            $lock->release();
        }

        return response()->json(['done' => $check->isDone()]);
    }

    private function runStep(SeoCheck $check, string $step, SiteAudit $audit): void
    {
        $results = $check->results ?? ['steps' => [], 'meta' => []];

        try {
            $out = $audit->run($check, $step, $results['meta'] ?? []);
            $results['steps'][$step] = ['checks' => $out['checks']];
            $results['meta'] = array_merge($results['meta'] ?? [], $out['meta']);
        } catch (UnsafeUrlException $e) {
            $results['steps'][$step] = ['checks' => [Check::make("{$step}_error", Check::INFO, 'Bỏ qua bước này', $e->getMessage())]];
        } catch (Throwable $e) {
            report($e);
            $results['steps'][$step] = ['checks' => [Check::make("{$step}_error", Check::INFO, 'Không chạy được bước này', 'Có lỗi khi kiểm tra ('.SiteAudit::STEPS[$step].'). Bạn có thể thử kiểm tra lại sau.')]];
        }

        $check->results = $results;
        if ($check->pendingSteps() === []) {
            $check->status = SeoCheck::DONE;
            $check->score = Scorer::score($check->checks());
            $check->finished_at = now();
        }
        $check->save();
    }

    public function show(SeoCheck $check): View
    {
        return view('seocheck::show', [
            'check' => $check,
            'stepLabels' => SiteAudit::STEPS,
        ]);
    }

    public function sitemap(): Response
    {
        $home = 'https://'.config('seocheck.public_domain').'/';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>'.e($home).'</loc></url>'
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
