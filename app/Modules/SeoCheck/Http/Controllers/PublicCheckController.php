<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SeoCheck\Models\SeoCheck;
use App\Modules\SeoCheck\Support\CheckRunner;
use App\Modules\SeoCheck\Support\Criteria;
use App\Modules\SeoCheck\Support\UnsafeUrlException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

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

    public function store(Request $request, CheckRunner $runner): RedirectResponse
    {
        $request->validate([
            'url' => ['required', 'string', 'max:2000'],
            'mode' => ['nullable', 'in:auto,site,article,blog'],
        ], ['url.required' => 'Hãy nhập địa chỉ website.']);

        try {
            $check = $runner->create($request->string('url'), $request->input('mode', 'auto'), $request->ip());
        } catch (UnsafeUrlException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }

        return redirect()->route('seocheck.public.show', $check)->with('reused', $check->wasReused);
    }

    public function step(SeoCheck $check, string $step, CheckRunner $runner): JsonResponse
    {
        abort_unless(in_array($step, $check->steps, true), 404);

        if (! $check->stepDone($step) && ! $runner->runStep($check, $step)) {
            return response()->json(['busy' => true], 409);
        }

        return response()->json(['done' => $check->fresh()->isDone()]);
    }

    public function show(SeoCheck $check): View
    {
        return view('seocheck::show', [
            'check' => $check,
            'stepLabels' => CheckRunner::STEP_LABELS,
            'stepUrl' => route('seocheck.public.step', [$check, '__STEP__']),
            'rerunUrl' => route('seocheck.public.store'),
            'aiUrl' => rtrim((string) config('app.url'), '/').'/seo-check/'.$check->uuid,
        ]);
    }

    /** Trang giải thích tiêu chí, tiêu chuẩn và tác dụng */
    public function criteria(): View
    {
        return view('seocheck::criteria', ['groups' => Criteria::groups()]);
    }

    public function sitemap(): Response
    {
        $base = 'https://'.config('seocheck.public_domain');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>'.e($base.'/').'</loc></url>'
            .'<url><loc>'.e($base.'/tieu-chi').'</loc></url>'
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
