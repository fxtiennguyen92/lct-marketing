<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Http\Controllers\Concerns\ResolvesPlan;
use App\Modules\MktPlan\Models\Campaign;
use App\Modules\MktPlan\Models\Comment;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Duyệt và góp ý. Quản lý gửi kế hoạch cho khách; khách duyệt cả kế hoạch, hoặc duyệt / yêu cầu sửa từng chiến dịch,
 * từng bài và bình luận chỗ cần sửa (khách không sửa trực tiếp). Quản lý sửa rồi đánh dấu góp ý đã xử lý, gửi lại.
 */
class ReviewController extends Controller
{
    use ResolvesPlan;

    public function index(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $comments = $plan->comments()->with('user')->get();
        $campaigns = $plan->campaigns()->get()->keyBy('id');
        $posts = $plan->posts()->whereIn('id', $comments->where('target_type', 'post')->pluck('target_id'))->get()->keyBy('id');

        return view('mktplan::plans.review', [
            'company' => $company,
            'plan' => $plan,
            'comments' => $comments,
            'campaigns' => $campaigns,
            'posts' => $posts,
            'stats' => [
                'campaigns' => $plan->campaigns()->get()->countBy('review_status')->all(),
                'posts' => $plan->posts()->get()->countBy('review_status')->all(),
            ],
        ]);
    }

    /** Quản lý gửi (lại) kế hoạch cho khách. */
    public function send(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        if (! $plan->campaigns()->exists()) {
            return back()->withErrors(['plan' => 'Kế hoạch chưa có chiến dịch, chưa gửi được.']);
        }
        $resend = $plan->sent_at !== null;
        $plan->update(['status' => 'sent', 'sent_at' => now(), 'version' => $resend ? $plan->version + 1 : $plan->version]);
        // Gửi lại: các mục khách yêu cầu sửa chuyển về chờ duyệt
        $plan->campaigns()->where('review_status', 'changes')->update(['review_status' => 'pending']);
        $plan->posts()->where('review_status', 'changes')->update(['review_status' => 'pending']);

        return back()->with('status', $resend ? "Đã gửi lại bản {$plan->version} cho khách." : 'Đã gửi kế hoạch cho khách duyệt.');
    }

    /** Duyệt cả kế hoạch (khách, hoặc Quản lý xác nhận thay khi khách duyệt ngoài hệ thống). */
    public function approve(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        abort_unless(in_array($plan->status, ['sent', 'changes'], true), 422, 'Kế hoạch chưa được gửi duyệt.');
        $plan->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $request->user()->id]);
        $plan->campaigns()->where('review_status', 'pending')->update(['review_status' => 'approved']);
        $plan->posts()->where('review_status', 'pending')->update(['review_status' => 'approved']);

        return back()->with('status', 'Đã duyệt kế hoạch.');
    }

    /** Quản lý mở lại kế hoạch đã duyệt để sửa. */
    public function reopen(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $plan->update(['status' => 'draft', 'approved_at' => null, 'approved_by' => null]);

        return back()->with('status', 'Đã mở lại kế hoạch để sửa. Gửi lại cho khách khi sửa xong.');
    }

    /** Duyệt / yêu cầu sửa một chiến dịch hoặc một bài (yêu cầu sửa phải kèm bình luận). */
    public function decide(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        abort_unless(in_array($plan->status, ['sent', 'changes'], true), 422, 'Kế hoạch không ở trạng thái chờ duyệt.');
        $data = $request->validate([
            'target_type' => ['required', Rule::in(['campaign', 'post'])],
            'target_id' => ['required', 'integer'],
            'decision' => ['required', Rule::in(['approved', 'changes'])],
            'body' => ['nullable', 'required_if:decision,changes', 'string', 'max:3000'],
        ], ['body.required_if' => 'Ghi rõ cần sửa gì.']);
        $target = $this->target($plan, $data['target_type'], (int) $data['target_id']);
        $target->update(['review_status' => $data['decision']]);
        if (filled($data['body'] ?? null)) {
            $this->addComment($request, $plan, $data['target_type'], $target->id, $data['body']);
        }
        if ($data['decision'] === 'changes') {
            $plan->update(['status' => 'changes']);
        }

        return $this->done($request, $data['decision'] === 'approved' ? 'Đã duyệt.' : 'Đã gửi yêu cầu sửa.');
    }

    public function comment(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $data = $request->validate([
            'target_type' => ['required', Rule::in(['plan', 'campaign', 'post'])],
            'target_id' => ['nullable', 'integer'],
            'body' => ['required', 'string', 'max:3000'],
        ], [], ['body' => 'nội dung góp ý']);
        $id = $data['target_type'] === 'plan' ? null : $this->target($plan, $data['target_type'], (int) $data['target_id'])->id;
        $this->addComment($request, $plan, $data['target_type'], $id, $data['body']);

        return $this->done($request, 'Đã gửi góp ý.');
    }

    public function resolve(Request $request, Company $company, Plan $plan, Comment $comment)
    {
        $plan = $this->plan($company, $plan);
        abort_unless($comment->plan_id === $plan->id, 404);
        $comment->update($comment->resolved_at ? ['resolved_at' => null, 'resolved_by' => null] : ['resolved_at' => now(), 'resolved_by' => $request->user()->id]);

        return $this->done($request, $comment->resolved_at ? 'Đã đánh dấu đã xử lý.' : 'Đã mở lại góp ý.');
    }

    private function addComment(Request $request, Plan $plan, string $type, ?int $id, string $body): void
    {
        $plan->comments()->create([
            'target_type' => $type,
            'target_id' => $id,
            'user_id' => $request->user()->id,
            'is_client' => ! $request->user()->isStaff(),
            'body' => trim($body),
        ]);
    }

    private function target(Plan $plan, string $type, int $id): Campaign|Post
    {
        $model = $type === 'campaign' ? Campaign::find($id) : Post::find($id);
        abort_unless($model && $model->plan_id === $plan->id, 404);

        return $model;
    }

    private function done(Request $request, string $message)
    {
        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $message]) : back()->with('status', $message);
    }
}
