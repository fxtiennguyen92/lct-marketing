<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\BriefInvite;
use Illuminate\Http\Request;

/**
 * Lớp 3 của brief: link gửi khách tự điền những điều chỉ khách biết (không cần đăng nhập, hạn 14 ngày, gửi một lần).
 * Câu trả lời vào trạng thái "chờ xem"; Quản lý chèn vào brief (trên form, chưa lưu) và AI dùng làm căn cứ khi gợi ý.
 */
class BriefInviteController extends Controller
{
    public function store(Request $request, Company $company)
    {
        $brief = Brief::forCompany($company);
        if (! $brief->exists) {
            $brief->company_id = $company->id;
            $brief->save();
        }
        $invite = BriefInvite::issue($brief, $request->user()->id);

        return response()->json([
            'url' => route('mktplan.invite.show', $invite),
            'expires' => $invite->expires_at->format('d/m/Y'),
            'message' => 'Đã tạo link brief. Gửi link này cho khách.',
        ]);
    }

    /** Đánh dấu đã chèn câu trả lời vào brief. */
    public function merged(Request $request, Company $company, BriefInvite $invite)
    {
        abort_unless($invite->brief?->company_id === $company->id, 404);
        $invite->update(['merged_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, Company $company, BriefInvite $invite)
    {
        abort_unless($invite->brief?->company_id === $company->id, 404);
        $invite->delete();

        return back()->with('status', 'Đã xoá link brief.');
    }

    // ---- Trang công khai cho khách ----

    public function show(BriefInvite $invite)
    {
        return view('mktplan::invite.show', ['invite' => $invite, 'company' => $invite->brief->company]);
    }

    public function submit(Request $request, BriefInvite $invite)
    {
        abort_unless($invite->isOpen(), 410, 'Link này đã được dùng hoặc đã hết hạn.');
        $rules = ['respondent' => ['nullable', 'string', 'max:120']];
        foreach (array_keys(BriefInvite::QUESTIONS) as $key) {
            $rules["answers.{$key}"] = ['nullable', 'string', 'max:3000'];
        }
        $data = $request->validate($rules);
        $answers = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : null, $data['answers'] ?? []));
        if (! $answers) {
            return back()->withErrors(['answers' => 'Vui lòng trả lời ít nhất một câu.'])->withInput();
        }
        $invite->update(['answers' => $answers, 'respondent' => $data['respondent'] ?? null, 'submitted_at' => now()]);

        return redirect()->route('mktplan.invite.show', $invite);
    }
}
