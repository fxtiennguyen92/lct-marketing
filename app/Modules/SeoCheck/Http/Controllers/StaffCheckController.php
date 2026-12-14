<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SeoCheck\Models\SeoCheck;
use App\Modules\SeoCheck\Support\AiVisibility;
use App\Modules\SeoCheck\Support\CheckRunner;
use App\Modules\SeoCheck\Support\ContentGrader;
use App\Modules\SeoCheck\Support\GeminiClient;
use App\Modules\SeoCheck\Support\UnsafeUrlException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Trang Check SEO trong LicorMarketing (chỉ Quản trị và Quản lý): kết quả kỹ thuật + phần AI (Gemini):
 * chấm nội dung từng trang kèm gợi ý viết lại, và kiểm tra độ hiện diện trên Gemini/Google AI.
 */
class StaffCheckController extends Controller
{
    public function index(): View
    {
        return view('seocheck::staff.index', [
            'recent' => SeoCheck::latest('id')->limit(30)->get(),
            'aiReady' => GeminiClient::configured(),
        ]);
    }

    public function store(Request $request, CheckRunner $runner): RedirectResponse
    {
        $request->validate(['url' => ['required', 'string', 'max:2000'], 'mode' => ['nullable', 'in:auto,site,article,blog'], 'fresh' => ['nullable', 'boolean']]);

        try {
            $check = $runner->create($request->string('url'), $request->input('mode', 'auto'), $request->ip(), $request->user()->id, reuse: ! $request->boolean('fresh'));
        } catch (UnsafeUrlException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }

        return redirect()->route('seocheck.staff.show', $check);
    }

    public function show(SeoCheck $check): View
    {
        return view('seocheck::staff.show', [
            'check' => $check,
            'stepLabels' => CheckRunner::STEP_LABELS,
            'stepUrl' => route('seocheck.staff.step', [$check, '__STEP__']),
            'rerunUrl' => route('seocheck.staff.store'),
            'aiUrl' => null,
            'publicUrl' => 'https://'.config('seocheck.public_domain').'/r/'.$check->uuid,
            'aiReady' => GeminiClient::configured(),
            'spentToday' => GeminiClient::spentToday(),
            'budget' => GeminiClient::dailyBudget(),
        ]);
    }

    public function step(SeoCheck $check, string $step, CheckRunner $runner): JsonResponse
    {
        abort_unless(in_array($step, $check->steps, true), 404);
        if (! $check->stepDone($step) && ! $runner->runStep($check, $step)) {
            return response()->json(['busy' => true], 409);
        }

        return response()->json(['done' => $check->fresh()->isDone()]);
    }

    /** Chấm nội dung trang thứ $index trong danh sách trang của lượt kiểm tra (trang chủ, bài viết, hoặc các bài của blog). */
    public function content(Request $request, SeoCheck $check, int $index, ContentGrader $grader): JsonResponse
    {
        $page = $check->meta()['pages'][$index] ?? null;
        abort_unless($page, 404);

        return $this->ai(function () use ($check, $index, $page, $grader, $request) {
            @set_time_limit(150);
            $result = $grader->grade($page['url'], $check->mode === 'site' ? 'home' : 'article', $check->id, $request->user()->id);
            $this->saveAi($check, function (array $ai) use ($index, $result) {
                $ai['content'][$index] = $result;

                return $ai;
            });
        });
    }

    /** Không gửi "questions": Gemini đặt câu hỏi. Có gửi: lưu bộ câu hỏi đã sửa (mỗi dòng một câu) và xoá kết quả cũ. */
    public function questions(Request $request, SeoCheck $check, AiVisibility $visibility): RedirectResponse
    {
        if ($request->has('questions')) {
            $request->validate(['questions' => ['required', 'string', 'max:3000']]);
            $questions = array_values(array_slice(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $request->input('questions')))), 0, 10));
            $this->saveAi($check, function (array $ai) use ($questions) {
                $ai['visibility']['questions'] = $questions;
                $ai['visibility']['answers'] = [];

                return $ai;
            });

            return back()->with('status', 'Đã lưu '.count($questions).' câu hỏi.');
        }

        try {
            @set_time_limit(120);
            $data = $visibility->questions($check, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['ai' => $e->getMessage()]);
        }
        $this->saveAi($check, function (array $ai) use ($data) {
            $ai['visibility'] = $data + ['answers' => []];

            return $ai;
        });

        return back()->with('status', 'Gemini đã đặt '.count($data['questions']).' câu hỏi. Bạn có thể sửa trước khi chạy.');
    }

    /** Hỏi câu thứ $index lần thứ $run ($step = "index-run"). Mỗi câu được hỏi nhiều lần để báo theo tỷ lệ. */
    public function visibility(Request $request, SeoCheck $check, string $step, AiVisibility $visibility): JsonResponse
    {
        [$index, $run] = array_map('intval', explode('-', $step));
        $v = $check->results['ai']['visibility'] ?? null;
        $question = $v['questions'][$index] ?? null;
        abort_unless(is_string($question) && $run < (int) config('seocheck.gemini.runs'), 404);

        return $this->ai(function () use ($check, $index, $run, $question, $v, $visibility, $request) {
            @set_time_limit(150);
            $names = array_merge([$v['brand'] ?? ''], $v['aliases'] ?? []);
            $answer = $visibility->ask($check, $question, $names, $request->user()->id);
            $this->saveAi($check, function (array $ai) use ($index, $run, $answer, $question) {
                // Bỏ qua nếu bộ câu hỏi đã đổi trong lúc chờ Gemini
                if (($ai['visibility']['questions'][$index] ?? null) === $question) {
                    $current = AiVisibility::normalize($ai['visibility']['answers'][$index] ?? null);
                    $current['runs'][$run] = $answer;
                    ksort($current['runs']);
                    $ai['visibility']['answers'][$index] = $current;
                }

                return $ai;
            });
        });
    }

    private function ai(Closure $work): JsonResponse
    {
        try {
            $work();
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Có lỗi khi gọi AI. Xem nhật ký để biết chi tiết.'], 500);
        }

        return response()->json(['ok' => true]);
    }

    /** Ghi phần results['ai'] dưới khoá chung của lượt kiểm tra (không ghi đè kết quả kỹ thuật đang chạy). */
    private function saveAi(SeoCheck $check, Closure $change): void
    {
        Cache::lock("seocheck:{$check->uuid}", 150)->block(60, function () use ($check, $change) {
            $check->refresh();
            $results = $check->results ?? ['steps' => [], 'meta' => []];
            $results['ai'] = $change($results['ai'] ?? []);
            $check->results = $results;
            $check->save();
        });
    }
}
