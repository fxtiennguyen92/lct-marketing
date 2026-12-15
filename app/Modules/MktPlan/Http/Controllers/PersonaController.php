<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\Persona;
use App\Modules\MktPlan\Support\BriefOptions;
use App\Modules\MktPlan\Support\Completeness;
use App\Modules\MktPlan\Support\PersonaFields;
use App\Modules\MktPlan\Support\Targeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Persona (1–3 cho mỗi brief). Trường rẽ nhánh B2B/B2C; target quảng cáo gợi ý từ persona.
 *
 * Trên trang Brief, persona mở trong popup: GET gọi bằng fetch (X-Requested-With) trả về nội dung popup,
 * lưu/xoá gọi bằng fetch trả JSON (danh sách persona + cột "Độ đầy đủ" vẽ lại) nên không rời trang Brief.
 * Mở thẳng đường dẫn thì vẫn có trang riêng như cũ.
 */
class PersonaController extends Controller
{
    public function create(Request $request, Company $company)
    {
        $brief = $this->brief($company);
        $this->ensureRoom($brief);

        return $this->form($request, $company, $brief, new Persona(['is_primary' => ! $brief->personas()->exists()]));
    }

    public function store(Request $request, Company $company)
    {
        $brief = $this->brief($company);
        $this->ensureRoom($brief);

        // Persona đầu tiên: dùng loại hình đang chọn trên form brief (có thể chưa lưu) và lưu luôn vào brief
        $type = $this->typeFor($request, $brief);
        if ($type !== $brief->business_type) {
            $brief->update(['business_type' => $type]);
        }

        $persona = new Persona;
        $persona->brief_id = $brief->id;
        $persona->sort = (int) $brief->personas()->max('sort') + 1;
        $this->save($request, $brief, $persona);

        return $this->done($request, $brief, 'Đã thêm persona "'.$persona->name.'".', fn () => redirect()->route('mktplan.personas.edit', $persona)
            ->with('status', 'Đã thêm persona "'.$persona->name.'". Xem lại phần target quảng cáo bên dưới.'));
    }

    public function edit(Request $request, Company $company, Persona $persona)
    {
        return $this->form($request, $company, $this->owned($company, $persona)->brief, $persona);
    }

    public function update(Request $request, Company $company, Persona $persona)
    {
        $persona = $this->owned($company, $persona);
        $this->save($request, $persona->brief, $persona);

        return $this->done($request, $persona->brief, 'Đã lưu persona "'.$persona->name.'".', fn () => redirect()->route('mktplan.brief.edit')
            ->with('status', 'Đã lưu persona "'.$persona->name.'".'));
    }

    public function destroy(Request $request, Company $company, Persona $persona)
    {
        $persona = $this->owned($company, $persona);
        $persona->delete();
        // Còn persona thì phải có một persona chính
        $brief = $persona->brief;
        if (! $brief->personas()->where('is_primary', true)->exists()) {
            $brief->personas()->first()?->update(['is_primary' => true]);
        }

        return $this->done($request, $brief, 'Đã xoá persona "'.$persona->name.'".', fn () => redirect()->route('mktplan.brief.edit')
            ->with('status', 'Đã xoá persona "'.$persona->name.'".'));
    }

    private function form(Request $request, Company $company, Brief $brief, Persona $persona)
    {
        $type = $persona->exists ? $brief->business_type : $this->typeFor($request, $brief);
        $requested = $request->query('type');
        $vars = [
            'company' => $company,
            'brief' => $brief,
            'persona' => $persona,
            'type' => $type,
            // Đã có persona nên không đổi được loại hình từ popup: báo để người dùng lưu brief trước
            'typeMismatch' => is_string($requested) && isset(BriefOptions::BUSINESS_TYPES[$requested]) && $requested !== $type,
            'groups' => PersonaFields::groups($type),
            'data' => old('data', $persona->data ?? []),
            // Chưa có target thì điền sẵn bản gợi ý từ persona
            'targeting' => old('targeting', $persona->targeting ?: Targeting::suggest($type, $persona->data ?? [])),
        ];

        return view($request->ajax() ? 'mktplan::personas.modal' : 'mktplan::personas.form', $vars);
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

    /** Gọi từ popup: JSON để vẽ lại danh sách persona và cột "Độ đầy đủ"; gọi thường: chuyển trang. */
    private function done(Request $request, Brief $brief, string $message, \Closure $redirect): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return $redirect();
        }
        $brief->load('personas');

        return response()->json([
            'message' => $message,
            'cards' => view('mktplan::brief._persona_cards', ['brief' => $brief])->render(),
            'completeness' => view('mktplan::brief._completeness', ['completeness' => Completeness::of($brief)])->render(),
        ]);
    }

    /** Loại hình cho persona mới: brief chưa có persona thì theo loại hình đang chọn trên form (type), không thì theo brief. */
    private function typeFor(Request $request, Brief $brief): string
    {
        $requested = $request->input('business_type', $request->query('type'));
        if (is_string($requested) && isset(BriefOptions::BUSINESS_TYPES[$requested]) && ! $brief->personas()->exists()) {
            return $requested;
        }

        return $brief->business_type;
    }

    private function ensureRoom(Brief $brief): void
    {
        abort_if($brief->personas()->count() >= BriefOptions::MAX_PERSONAS, 422, 'Mỗi công ty có tối đa '.BriefOptions::MAX_PERSONAS.' persona.');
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
