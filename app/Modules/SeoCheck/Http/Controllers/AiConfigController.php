<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Modules\SeoCheck\Models\SeoCheckAiCall;
use App\Modules\SeoCheck\Support\GeminiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Cấu hình AI của Check SEO (chỉ quản trị viên): API key Gemini, trần chi phí ngày, nhật ký gọi AI. */
class AiConfigController extends Controller
{
    public function edit(): View
    {
        $key = GeminiClient::apiKey();

        return view('seocheck::admin.config', [
            'keyHint' => $key ? '••••'.substr($key, -4) : null,
            'keyFromEnv' => ! Setting::get(GeminiClient::KEY_SETTING) && config('seocheck.gemini.api_key'),
            'budget' => GeminiClient::dailyBudget(),
            'spentToday' => GeminiClient::spentToday(),
            'spentMonth' => SeoCheckAiCall::spentSince(now()->startOfMonth()),
            'searchesMonth' => (int) SeoCheckAiCall::where('created_at', '>=', now()->startOfMonth())->sum('search_queries'),
            'models' => config('seocheck.gemini.models'),
            'calls' => SeoCheckAiCall::with('check', 'user')->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'api_key' => ['nullable', 'string', 'max:200'],
            'remove_key' => ['nullable', 'boolean'],
            'budget' => ['required', 'numeric', 'min:0', 'max:500'],
        ]);

        if ($request->boolean('remove_key')) {
            Setting::put(GeminiClient::KEY_SETTING, null, $request->user()->id);
        } elseif (filled($request->input('api_key'))) {
            Setting::put(GeminiClient::KEY_SETTING, trim($request->input('api_key')), $request->user()->id);
        }
        Setting::put(GeminiClient::BUDGET_SETTING, (string) (float) $request->input('budget'), $request->user()->id);

        return back()->with('status', 'Đã lưu cấu hình AI.');
    }
}
