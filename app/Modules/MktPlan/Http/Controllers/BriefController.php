<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\BriefInvite;
use App\Modules\MktPlan\Support\AiClient;
use App\Modules\MktPlan\Support\BriefAssistant;
use App\Modules\MktPlan\Support\BriefOptions;
use App\Modules\MktPlan\Support\Completeness;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Brief của công ty: kênh, doanh nghiệp, định hướng nội dung (persona sửa ở PersonaController). */
class BriefController extends Controller
{
    public function edit(Company $company)
    {
        $brief = Brief::forCompany($company);
        $brief->setRelation('personas', $brief->exists ? $brief->personas()->get() : collect());

        return view('mktplan::brief.edit', [
            'company' => $company,
            'brief' => $brief,
            'completeness' => Completeness::of($brief),
            'invites' => $brief->exists ? BriefInvite::where('brief_id', $brief->id)->latest()->limit(5)->get() : collect(),
            'aiReady' => AiClient::configured(),
        ]);
    }

    /**
     * AI điền sẵn: đọc website/blog, số liệu kênh, câu trả lời của khách → gợi ý (JSON). Không lưu gì;
     * trang Brief chỉ điền vào ô còn trống, Quản lý xem lại rồi bấm Lưu.
     */
    public function suggest(Request $request, Company $company, BriefAssistant $assistant)
    {
        $form = $request->validate([
            'business_type' => ['nullable', Rule::in(array_keys(BriefOptions::BUSINESS_TYPES))],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'blog_url' => ['nullable', 'url:http,https', 'max:255'],
        ], [], ['website_url' => 'link website', 'blog_url' => 'link blog']);
        @set_time_limit(150);

        $brief = Brief::forCompany($company);
        $brief->setRelation('company', $company);
        $brief->setRelation('personas', $brief->exists ? $brief->personas()->get() : collect());

        try {
            return response()->json($assistant->suggest($brief, $form, $request->user()->id));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function update(Request $request, Company $company)
    {
        $data = $request->validate([
            'business_type' => ['required', Rule::in(array_keys(BriefOptions::BUSINESS_TYPES))],
            'channels' => ['array'],
            'channels.*' => [Rule::in(array_keys(BriefOptions::CHANNELS))],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'facebook_url' => ['nullable', 'url:http,https', 'max:255'],
            'linkedin_url' => ['nullable', 'url:http,https', 'max:255'],
            'blog_url' => ['nullable', 'url:http,https', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
            'products' => ['nullable', 'string', 'max:3000'],
            'usp' => ['nullable', 'string', 'max:2000'],
            'region' => ['nullable', 'string', 'max:255'],
            'seasons' => ['nullable', 'string', 'max:2000'],
            'offers' => ['nullable', 'string', 'max:2000'],
            'primary_cta' => ['nullable', Rule::in(array_keys(BriefOptions::CTAS))],
            'capacity' => ['array'],
            'capacity.*' => [Rule::in(array_keys(BriefOptions::CAPACITY))],
            'voice' => ['array'],
            'voice.pronoun' => ['nullable', 'string', 'max:60'],
            'pillars' => ['array', 'max:'.BriefOptions::MAX_PILLARS],
            'pillars.*.name' => ['nullable', 'string', 'max:120'],
            'pillars.*.description' => ['nullable', 'string', 'max:500'],
            'dos' => ['nullable', 'string', 'max:2000'],
            'donts' => ['nullable', 'string', 'max:2000'],
            'banned_words' => ['nullable', 'string', 'max:1000'],
            'sample_links' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'website_url' => 'link website', 'facebook_url' => 'link fanpage', 'linkedin_url' => 'link LinkedIn', 'blog_url' => 'link blog',
            'pillars' => 'trụ cột nội dung',
        ]);

        // Giọng thương hiệu: chỉ giữ các thanh trượt hợp lệ (1–5) và cách xưng hô
        $voice = [];
        foreach (array_keys(BriefOptions::VOICE_AXES) as $axis) {
            $v = (int) ($request->input("voice.{$axis}") ?? 0);
            if ($v >= 1 && $v <= 5) {
                $voice[$axis] = $v;
            }
        }
        if (filled($data['voice']['pronoun'] ?? null)) {
            $voice['pronoun'] = trim($data['voice']['pronoun']);
        }

        $pillars = collect($data['pillars'] ?? [])
            ->map(fn ($p) => ['name' => trim($p['name'] ?? ''), 'description' => trim($p['description'] ?? '')])
            ->filter(fn ($p) => $p['name'] !== '')->values()->all();

        $brief = Brief::forCompany($company);
        $brief->fill([
            ...collect($data)->except(['voice', 'pillars', 'channels', 'capacity'])->all(),
            'channels' => array_values(array_intersect(array_keys(BriefOptions::CHANNELS), $data['channels'] ?? [])),
            'capacity' => array_values($data['capacity'] ?? []),
            'voice' => $voice ?: null,
            'pillars' => $pillars ?: null,
            'updated_by' => $request->user()->id,
        ]);
        $brief->company_id = $company->id;
        $brief->save();

        return redirect()->route('mktplan.brief.edit')->with('status', 'Đã lưu brief.');
    }
}
