<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
        $company->update($this->validated($request, $company));
        $company->users()->sync($request->input('users', []));

        return redirect()->route('admin.companies.index')->with('status', "Đã cập nhật {$company->name}.");
    }

    public function destroy(Request $request, Company $company)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Chỉ quản trị viên được xoá công ty.');
        $company->delete();

        return redirect()->route('admin.companies.index')->with('status', 'Đã xoá công ty và toàn bộ dữ liệu.');
    }

    private function validated(Request $request, ?Company $company = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('companies')->ignore($company)],
            'website' => ['nullable', 'url', 'max:255'],
            'brand_keywords' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'users' => ['array'],
            'users.*' => ['integer', 'exists:users,id'],
        ]);

        $data['slug'] = $data['slug'] ?: Str::slug($data['name']).($company ? '' : '-'.Str::lower(Str::random(4)));
        $data['brand_keywords'] = collect(explode(',', (string) ($data['brand_keywords'] ?? '')))
            ->map(fn ($k) => trim($k))->filter()->values()->all();
        $data['is_active'] = $request->boolean('is_active');
        unset($data['users']);

        return $data;
    }

    private function users()
    {
        return User::where('role', 'user')->orderBy('name')->get(['id', 'name', 'email']);
    }
}
