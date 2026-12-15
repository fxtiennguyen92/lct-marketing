<?php

namespace App\Modules\MktPlan\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Modules\MktPlan\Models\AdBenchmark;
use App\Modules\MktPlan\Models\RateCard;
use App\Modules\MktPlan\Support\AiSettings;
use App\Modules\SeoCheck\Support\GeminiClient;
use Illuminate\Http\Request;

/**
 * Cài đặt → Plan Marketing (chỉ Quản trị): model Gemini cho từng việc, trần chi phí ngày,
 * bảng đơn giá sản xuất, benchmark quảng cáo. Áp dụng cho mọi công ty.
 */
class ConfigController extends Controller
{
    public function edit()
    {
        return view('mktplan::admin.config', [
            'models' => collect(AiSettings::TASKS)->map(fn ($t, $key) => AiSettings::model($key))->all(),
            'budget' => AiSettings::dailyBudget(),
            'geminiReady' => class_exists(GeminiClient::class) && GeminiClient::configured(),
            'rates' => RateCard::orderBy('sort')->orderBy('id')->get(),
            'benchmarks' => AdBenchmark::orderBy('channel')->orderBy('industry')->orderBy('id')->get(),
        ]);
    }

    public function updateAi(Request $request)
    {
        $rules = ['budget' => ['required', 'numeric', 'min:0', 'max:500']];
        foreach (array_keys(AiSettings::TASKS) as $task) {
            // Cho phép tên model ngoài danh sách gợi ý (Google ra model mới thường xuyên)
            $rules["models.{$task}"] = ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9.\-]*$/'];
        }
        $data = $request->validate($rules, ['models.*.regex' => 'Tên model chỉ gồm chữ thường, số, dấu chấm và gạch ngang (vd gemini-3.5-flash).'], ['budget' => 'trần chi phí']);

        foreach (array_keys(AiSettings::TASKS) as $task) {
            AiSettings::setModel($task, $data['models'][$task], $request->user()->id);
        }
        Setting::put(AiSettings::BUDGET_SETTING, (string) $data['budget'], $request->user()->id);

        return back()->with('status', 'Đã lưu cấu hình AI.');
    }

    public function updateRates(Request $request)
    {
        $data = $request->validate([
            'rates' => ['array'],
            'rates.*.price_low' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'rates.*.price_high' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'rates.*.note' => ['nullable', 'string', 'max:500'],
        ], [], ['rates.*.price_low' => 'giá thấp', 'rates.*.price_high' => 'giá cao']);

        foreach ($data['rates'] ?? [] as $id => $row) {
            $rate = RateCard::find($id);
            if (! $rate) {
                continue;
            }
            [$low, $high] = [$row['price_low'] ?? null, $row['price_high'] ?? null];
            // Chỉ nhập một giá thì dùng cho cả hai; nhập ngược thì đổi chỗ
            $low ??= $high;
            $high ??= $low;
            if ($low !== null && $low > $high) {
                [$low, $high] = [$high, $low];
            }
            $rate->update(['price_low' => $low, 'price_high' => $high, 'note' => $row['note'] ?? null]);
        }

        return back()->with('status', 'Đã lưu bảng đơn giá.');
    }

    public function updateBenchmarks(Request $request)
    {
        $rules = [
            'benchmarks' => ['array'],
            'benchmarks.*.ctr' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'benchmarks.*.source' => ['nullable', 'string', 'max:255'],
            'benchmarks.*.checked_at' => ['nullable', 'date'],
        ];
        foreach (array_keys(AdBenchmark::METRICS) as $m) {
            foreach (array_keys(AdBenchmark::LEVELS) as $l) {
                $rules["benchmarks.*.{$m}_{$l}"] = ['nullable', 'integer', 'min:0', 'max:1000000000'];
            }
        }
        $data = $request->validate($rules);

        foreach ($data['benchmarks'] ?? [] as $id => $row) {
            $benchmark = AdBenchmark::find($id);
            if (! $benchmark) {
                continue;
            }
            $values = ['ctr' => $row['ctr'] ?? null, 'source' => $row['source'] ?? null, 'checked_at' => $row['checked_at'] ?? null];
            foreach (array_keys(AdBenchmark::METRICS) as $m) {
                foreach (array_keys(AdBenchmark::LEVELS) as $l) {
                    $values["{$m}_{$l}"] = $row["{$m}_{$l}"] ?? null;
                }
            }
            $benchmark->update($values);
        }

        return back()->with('status', 'Đã lưu benchmark quảng cáo.');
    }
}
