<?php

namespace App\Modules\Radar\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Setting;
use App\Modules\Radar\Models\CompanyModule;
use App\Modules\Radar\Models\Competitor;
use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Profile;
use App\Modules\Radar\Models\Source;
use App\Modules\Radar\Support\AiClient;
use App\Modules\Radar\Support\RadarAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Cấu hình Radar: công ty bật module + hồ sơ, template ngành, nguồn 3 tầng, API key. */
class ConfigController extends Controller
{
    public function index(Request $request)
    {
        $enabled = CompanyModule::where('module', RadarAccess::MODULE)->pluck('company_id')->flip();

        return view('radar::admin.config', [
            'companies' => Company::where('is_active', true)->orderBy('name')->get(),
            'enabled' => $enabled,
            'profiles' => Profile::with('industry:id,name')->get()->keyBy('company_id'),
            'industries' => Industry::withCount(['profiles', 'sources'])->orderBy('name')->get(),
            'systemSources' => Source::whereNull('company_id')->whereNull('industry_id')->orderBy('type')->orderBy('value')->get(),
            'hasKey' => AiClient::configured(),
            'keyFromEnv' => ! Setting::get(AiClient::SETTING_KEY) && config('radar.ai.api_key'),
            'secretSet' => (bool) config('radar.secret'),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate(['anthropic_key' => ['nullable', 'string', 'max:300'], 'remove_key' => ['boolean']]);
        if ($request->boolean('remove_key')) {
            Setting::put(AiClient::SETTING_KEY, null);
        } elseif (! empty($data['anthropic_key'])) {
            Setting::put(AiClient::SETTING_KEY, trim($data['anthropic_key']), $request->user()->id);
        }

        return back()->with('status', 'Đã lưu cấu hình AI.');
    }

    public function storeIndustry(Request $request)
    {
        $data = $this->industryData($request);
        $industry = Industry::create($data);

        return redirect()->route('radar.admin.industries.edit', $industry)->with('status', "Đã tạo ngành {$industry->name}. Thêm từ khoá, hashtag và nguồn cho ngành bên dưới.");
    }

    public function editIndustry(Industry $industry)
    {
        return view('radar::admin.industry', [
            'industry' => $industry,
            'sources' => $industry->sources()->orderBy('type')->orderBy('value')->get(),
        ]);
    }

    public function updateIndustry(Request $request, Industry $industry)
    {
        $industry->update($this->industryData($request, $industry));

        return back()->with('status', 'Đã lưu template ngành.');
    }

    public function destroyIndustry(Industry $industry)
    {
        $industry->delete();

        return redirect()->route('radar.admin.config')->with('status', 'Đã xoá ngành.');
    }

    public function storeSource(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('radar.source_types')))],
            'values' => ['required', 'string', 'max:20000'],
            'label' => ['nullable', 'string', 'max:255'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'industry_id' => ['nullable', 'exists:radar_industries,id'],
        ]);

        // Nhập nhiều giá trị một lần: mỗi dòng hoặc mỗi dấu phẩy là một nguồn
        $values = collect(preg_split('/[\r\n,]+/', $data['values']))->map(fn ($v) => trim($v))->filter()->unique();
        foreach ($values as $value) {
            Source::firstOrCreate([
                'type' => $data['type'],
                'value' => mb_substr($value, 0, 500),
                'company_id' => $data['company_id'] ?? null,
                'industry_id' => empty($data['company_id']) ? ($data['industry_id'] ?? null) : null,
            ], ['label' => $data['label'] ?? null, 'is_active' => true]);
        }

        return back()->with('status', 'Đã thêm '.$values->count().' nguồn.');
    }

    public function toggleSource(Source $source)
    {
        $source->update(['is_active' => ! $source->is_active]);

        return back()->with('status', $source->is_active ? 'Đã bật nguồn.' : 'Đã tắt nguồn.');
    }

    public function destroySource(Source $source)
    {
        $source->delete();

        return back()->with('status', 'Đã xoá nguồn.');
    }

    public function toggleModule(Request $request, Company $company)
    {
        $module = CompanyModule::where('company_id', $company->id)->where('module', RadarAccess::MODULE)->first();
        if ($module) {
            $module->delete();
            $msg = "Đã tắt Radar cho {$company->name}.";
        } else {
            CompanyModule::create(['company_id' => $company->id, 'module' => RadarAccess::MODULE, 'enabled_by' => $request->user()->id]);
            Profile::firstOrCreate(['company_id' => $company->id]);
            $msg = "Đã bật Radar cho {$company->name}. Điền hồ sơ doanh nghiệp để radar chấm điểm trend chính xác hơn.";
        }

        return back()->with('status', $msg);
    }

    public function editCompany(Company $company)
    {
        return view('radar::admin.company', [
            'company' => $company,
            'profile' => Profile::firstOrNew(['company_id' => $company->id]),
            'enabled' => RadarAccess::companyHasModule($company),
            'industries' => Industry::orderBy('name')->get(['id', 'name']),
            'competitors' => Competitor::where('company_id', $company->id)->orderBy('name')->get(),
            'sources' => Source::where('company_id', $company->id)->orderBy('type')->orderBy('value')->get(),
        ]);
    }

    public function updateCompany(Request $request, Company $company)
    {
        $data = $request->validate([
            'industry_id' => ['nullable', 'exists:radar_industries,id'],
            'niche' => ['nullable', 'string', 'max:255'],
            'products' => ['nullable', 'string', 'max:3000'],
            'usp' => ['nullable', 'string', 'max:2000'],
            'audience' => ['nullable', 'string', 'max:2000'],
            'region' => ['nullable', 'string', 'max:255'],
            'brand_voice' => ['nullable', 'string', 'max:255'],
            'production_capacity' => ['nullable', 'string', 'max:2000'],
            'forbidden_topics' => ['nullable', 'string', 'max:2000'],
            'channels' => ['nullable', 'string', 'max:500'],
        ]);
        $data['forbidden_topics'] = $this->list($data['forbidden_topics'] ?? '');
        $data['channels'] = $this->list($data['channels'] ?? '');
        Profile::updateOrCreate(['company_id' => $company->id], $data);

        return back()->with('status', 'Đã lưu hồ sơ doanh nghiệp.');
    }

    public function storeCompetitor(Request $request, Company $company)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'facebook_page' => ['nullable', 'string', 'max:255'],
            'tiktok_handle' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        Competitor::create($data + ['company_id' => $company->id]);

        return back()->with('status', 'Đã thêm đối thủ.');
    }

    public function destroyCompetitor(Competitor $competitor)
    {
        $competitor->delete();

        return back()->with('status', 'Đã xoá đối thủ.');
    }

    private function industryData(Request $request, ?Industry $industry = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:60', 'alpha_dash', Rule::unique('radar_industries', 'slug')->ignore($industry?->id)],
            'description' => ['nullable', 'string', 'max:3000'],
            'seasonal_events' => ['nullable', 'string', 'max:5000'],
            'banned_terms' => ['nullable', 'string', 'max:3000'],
            'content_formats' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['boolean'],
        ]);
        $data['slug'] = ($data['slug'] ?? '') ?: Str::slug($data['name']);
        if (Industry::where('slug', $data['slug'])->when($industry, fn ($q) => $q->whereKeyNot($industry->id))->exists()) {
            $data['slug'] .= '-'.Str::lower(Str::random(4));
        }
        $data['seasonal_events'] = $this->events($data['seasonal_events'] ?? '');
        $data['banned_terms'] = $this->list($data['banned_terms'] ?? '');
        $data['content_formats'] = $this->list($data['content_formats'] ?? '');
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    /** "a, b\nc" → ['a', 'b', 'c'] */
    private function list(string $text): array
    {
        return collect(preg_split('/[\r\n,]+/', $text))->map(fn ($v) => trim($v))->filter()->unique()->values()->all();
    }

    /** Mỗi dòng: "Tên sự kiện | tháng | ngày | số ngày chuẩn bị trước" */
    private function events(string $text): array
    {
        return collect(preg_split('/\r\n|\n/', $text))->map(function ($line) {
            $parts = array_map('trim', explode('|', $line));
            if (($parts[0] ?? '') === '' || ! is_numeric($parts[1] ?? null)) {
                return null;
            }

            return [
                'name' => $parts[0],
                'month' => max(1, min(12, (int) $parts[1])),
                'day' => is_numeric($parts[2] ?? null) ? max(1, min(31, (int) $parts[2])) : null,
                'lead_days' => is_numeric($parts[3] ?? null) ? (int) $parts[3] : 21,
            ];
        })->filter()->values()->all();
    }
}
