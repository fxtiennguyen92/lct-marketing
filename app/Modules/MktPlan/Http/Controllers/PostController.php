<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Http\Controllers\Concerns\ResolvesPlan;
use App\Modules\MktPlan\Models\Campaign;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use App\Modules\MktPlan\Models\PostVersion;
use App\Modules\MktPlan\Support\ContentWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Một bài trong lịch: xem (popup), sửa tay, viết lại bằng AI có ghi chú, khôi phục phiên bản cũ, thêm/xoá bài.
 * Khách xem được (chỉ đọc) và góp ý ở ReviewController.
 */
class PostController extends Controller
{
    use ResolvesPlan;

    public function show(Request $request, Company $company, Plan $plan, Post $post)
    {
        $plan = $this->plan($company, $plan);
        abort_unless($post->plan_id === $plan->id, 404);
        $post->load(['campaign', 'versions.user']);

        return view('mktplan::posts.modal', [
            'company' => $company,
            'plan' => $plan,
            'post' => $post,
            'comments' => $plan->comments()->where('target_type', 'post')->where('target_id', $post->id)->with('user')->get(),
            'staff' => $request->user()->isStaff(),
        ]);
    }

    public function store(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $data = $request->validate([
            'channel' => ['required', Rule::in($plan->brief_snapshot['channels'] ?? [])],
            'publish_at' => ['required', 'date', 'after_or_equal:'.$plan->start_month->toDateString(), 'before_or_equal:'.$plan->endMonth()->endOfMonth()->toDateTimeString()],
            'title' => ['required', 'string', 'max:255'],
        ], [], ['publish_at' => 'ngày đăng', 'title' => 'chủ đề']);
        $at = CarbonImmutable::parse($data['publish_at']);
        $post = $plan->posts()->create([
            'channel' => $data['channel'],
            'publish_at' => $at,
            'month' => $at->startOfMonth()->toDateString(),
            'title' => trim($data['title']),
            'format' => $data['channel'] === 'blog' ? 'article' : 'image',
            'funnel' => 'tofu',
            'mix' => 'value',
            'framework' => 'aida',
        ]);

        return redirect()->route('mktplan.plans.calendar', [$plan, 'month' => $at->format('Y-m')])->with('status', 'Đã thêm bài "'.$post->title.'". Mở bài để viết nháp.');
    }

    public function update(Request $request, Company $company, Plan $plan, Post $post)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless($post->plan_id === $plan->id, 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'publish_at' => ['required', 'date', 'after_or_equal:'.$plan->start_month->toDateString(), 'before_or_equal:'.$plan->endMonth()->endOfMonth()->toDateTimeString()],
            'format' => ['required', Rule::in(array_keys(Post::FORMATS))],
            'mix' => ['required', Rule::in(array_keys(Post::MIX))],
            'funnel' => ['required', Rule::in(array_keys(Campaign::FUNNELS))],
            'framework' => ['required', Rule::in(array_keys(Post::FRAMEWORKS))],
            'campaign_id' => ['nullable', Rule::exists('mkt_campaigns', 'id')->where('plan_id', $plan->id)],
            'pillar' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:60000'],
            'hashtags' => ['nullable', 'string', 'max:500'],
            'cta' => ['nullable', 'string', 'max:255'],
            'visual_brief' => ['nullable', 'string', 'max:2000'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:200'],
        ], [], ['title' => 'chủ đề', 'publish_at' => 'ngày đăng']);
        $at = CarbonImmutable::parse($data['publish_at']);
        $bodyChanged = ($data['body'] ?? null) !== $post->body;
        $meta = $post->blog_meta ?? [];
        foreach (['meta_title', 'meta_description'] as $k) {
            $meta[$k] = $data[$k] ?? null;
            unset($data[$k]);
        }
        $post->update($data + ['publish_at' => $at, 'month' => $at->startOfMonth()->toDateString(), 'blog_meta' => array_filter($meta) ?: null]);
        if ($bodyChanged && filled($post->body)) {
            $post->versions()->create(['title' => $post->title, 'body' => $post->body, 'hashtags' => $post->hashtags, 'note' => 'Sửa tay', 'user_id' => $request->user()->id]);
        }

        return $this->done($request, $plan, $post, 'Đã lưu bài.');
    }

    public function rewrite(Request $request, Company $company, Plan $plan, Post $post, ContentWriter $writer)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless($post->plan_id === $plan->id, 404);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        @set_time_limit(150);
        try {
            if (blank($post->title)) {
                throw new RuntimeException('Bài chưa có chủ đề.');
            }
            $writer->rewrite($post, filled($data['note'] ?? null) ? $data['note'] : 'Viết lại hay hơn, tự nhiên hơn, giữ nguyên ý chính.', $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => 'AI đã viết lại bài. Bản cũ vẫn lưu ở mục Phiên bản.']);
    }

    public function restore(Request $request, Company $company, Plan $plan, Post $post, PostVersion $version)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless($post->plan_id === $plan->id && $version->post_id === $post->id, 404);
        $post->update(['body' => $version->body, 'hashtags' => $version->hashtags]);
        $post->versions()->create(['title' => $post->title, 'body' => $version->body, 'hashtags' => $version->hashtags, 'note' => 'Khôi phục bản lúc '.$version->created_at->format('H:i d/m'), 'user_id' => $request->user()->id]);

        return response()->json(['ok' => true, 'message' => 'Đã khôi phục phiên bản.']);
    }

    public function destroy(Request $request, Company $company, Plan $plan, Post $post)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless($post->plan_id === $plan->id, 404);
        $post->delete();

        return response()->json(['ok' => true, 'message' => 'Đã xoá bài.']);
    }

    private function done(Request $request, Plan $plan, Post $post, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('mktplan.plans.calendar', [$plan, 'month' => $post->month->format('Y-m')])->with('status', $message);
    }
}
