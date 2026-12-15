<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\Persona;
use App\Modules\MktPlan\Support\BriefOptions;
use App\Modules\MktPlan\Support\PersonaFields;
use App\Modules\MktPlan\Support\Targeting;
use Illuminate\Http\Request;

/** Persona (1–3 cho mỗi brief). Trường rẽ nhánh B2B/B2C theo brief; target quảng cáo gợi ý từ persona. */
class PersonaController extends Controller
{
    public function create(Company $company)
    {
        $brief = $this->brief($company);
        abort_if($brief->personas()->count() >= BriefOptions::MAX_PERSONAS, 422, 'Mỗi công ty có tối đa '.BriefOptions::MAX_PERSONAS.' persona.');

        return $this->form($company, $brief, new Persona(['is_primary' => ! $brief->personas()->exists()]));
    }

    public function store(Request $request, Company $company)
    {
        $brief = $this->brief($company);
        abort_if($brief->personas()->count() >= BriefOptions::MAX_PERSONAS, 422, 'Mỗi công ty có tối đa '.BriefOptions::MAX_PERSONAS.' persona.');
        $persona = new Persona;
        $persona->brief_id = $brief->id;
        $persona->sort = (int) $brief->personas()->max('sort') + 1;
        $this->save($request, $brief, $persona);

        return redirect()->route('mktplan.personas.edit', $persona)->with('status', 'Đã thêm persona "'.$persona->name.'". Xem lại phần target quảng cáo bên dưới.');
    }

    public function edit(Company $company, Persona $persona)
    {
        return $this->form($company, $this->owned($company, $persona)->brief, $persona);
    }

    public function update(Request $request, Company $company, Persona $persona)
    {
        $persona = $this->owned($company, $persona);
        $this->save($request, $persona->brief, $persona);

        return redirect()->route('mktplan.brief.edit')->with('status', 'Đã lưu persona "'.$persona->name.'".');
    }

    public function destroy(Company $company, Persona $persona)
    {
        $persona = $this->owned($company, $persona);
        $persona->delete();
        // Còn persona thì phải có một persona chính
        $brief = $persona->brief;
        if (! $brief->personas()->where('is_primary', true)->exists()) {
            $brief->personas()->first()?->update(['is_primary' => true]);
        }

        return redirect()->route('mktplan.brief.edit')->with('status', 'Đã xoá persona "'.$persona->name.'".');
    }

    private function form(Company $company, Brief $brief, Persona $persona)
    {
        $data = old('data', $persona->data ?? []);
        $suggested = Targeting::suggest($brief->business_type, $persona->data ?? []);

        return view('mktplan::personas.form', [
            'company' => $company,
            'brief' => $brief,
            'persona' => $persona,
            'groups' => PersonaFields::groups($brief->business_type),
            'data' => $data,
            // Chưa có target thì điền sẵn bản gợi ý từ persona
            'targeting' => old('targeting', $persona->targeting ?: $suggested),
            'suggested' => $suggested,
        ]);
    }

    private function save(Request $request, Brief $brief, Persona $persona): void
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'data' => ['array'],
            'targeting' => ['array'],
        ], [], ['name' => 'tên persona']);

        $data = PersonaFields::clean($brief->business_type, (array) $request->input('data', []));
        $targeting = Targeting::clean((array) $request->input('targeting', []));
        // Lần đầu lưu mà chưa sửa target: lấy gợi ý từ chính dữ liệu vừa nhập
        if (! $persona->exists && ! $targeting) {
            $targeting = Targeting::suggest($brief->business_type, $data);
        }

        $persona->fill([
            'name' => trim($request->input('name')),
            'data' => $data ?: null,
            'targeting' => $targeting ?: null,
            'is_primary' => $request->boolean('is_primary') || ! $brief->personas()->whereKeyNot($persona->id)->exists(),
        ])->save();

        if ($persona->is_primary) {
            $brief->personas()->whereKeyNot($persona->id)->update(['is_primary' => false]);
        }
    }

    private function brief(Company $company): Brief
    {
        $brief = Brief::forCompany($company);
        if (! $brief->exists) {
            $brief->company_id = $company->id;
            $brief->save();
        }

        return $brief;
    }

    private function owned(Company $company, Persona $persona): Persona
    {
        abort_unless($persona->brief?->company_id === $company->id, 404);

        return $persona;
    }
}
