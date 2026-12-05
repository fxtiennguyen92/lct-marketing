<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\Packages;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index()
    {
        return view('admin.companies.index', [
            'companies' => Company::withCount('users')->with('dataSources')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.companies.form', ['company' => new Company(['is_active' => true]), 'users' => $this->users()]);
    }

    public function store(Request $request)
    {
        $company = Company::create($this->validated($request));
        $this->saveLogo($request, $company);
        $company->users()->sync($request->input('users', []));
        $company->getOrCreateDashboard();

        return redirect()->route('admin.companies.index')->with('status', "Đã tạo công ty {$company->name}.");
    }

    public function edit(Company $company)
    {
        return view('admin.companies.form', ['company' => $company->load('users'), 'users' => $this->users()]);
    }

    public function update(Request $request, Company $company)
    {
        $company->update($this->validated($request));
        $this->saveLogo($request, $company);
        $company->users()->sync($request->input('users', []));

        return redirect()->route('admin.companies.index')->with('status', "Đã cập nhật {$company->name}.");
    }

    /** Bật / tắt một gói của công ty. */
    public function package(Request $request, Company $company, string $package)
    {
        $def = Packages::all()[$package] ?? abort(404);
        $on = ! Packages::enabled($company, $package);
        Packages::set($company, $package, $on, $request->user()->id);

        return back()->with('status', ($on ? 'Đã bật' : 'Đã tắt').' gói "'.$def['name'].'" cho '.$company->name.($on ? '.' : '. Dữ liệu đã có được giữ lại.'));
    }

    public function destroy(Request $request, Company $company)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Chỉ quản trị viên được xoá công ty.');
        $company->deleteLogo();
        $company->delete();

        return redirect()->route('admin.companies.index')->with('status', 'Đã xoá công ty và toàn bộ dữ liệu.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'brand_keywords' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            // Không nhận SVG: file SVG có thể chứa mã chạy được khi mở trực tiếp
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['boolean'],
            'users' => ['array'],
            'users.*' => ['integer', 'exists:users,id'],
        ]);

        $data['brand_keywords'] = collect(explode(',', (string) ($data['brand_keywords'] ?? '')))
            ->map(fn ($k) => trim($k))->filter()->values()->all();
        $data['is_active'] = $request->boolean('is_active');
        unset($data['users'], $data['logo'], $data['remove_logo']);

        return $data;
    }

    /** Lưu logo mới (thay logo cũ) hoặc xoá logo nếu được yêu cầu. */
    private function saveLogo(Request $request, Company $company): void
    {
        if ($request->hasFile('logo')) {
            $company->deleteLogo();
            $company->update(['logo_path' => $request->file('logo')->store('logos', 'public')]);
        } elseif ($request->boolean('remove_logo')) {
            $company->deleteLogo();
            $company->update(['logo_path' => null]);
        }
    }

    private function users()
    {
        return User::where('role', 'user')->orderBy('name')->get(['id', 'name', 'email']);
    }
}
