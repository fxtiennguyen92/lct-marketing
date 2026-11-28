<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users.index', [
            'users' => User::with('companies:id,name')->orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return view('admin.users.form', [
            'user' => new User(['role' => Role::User, 'is_active' => true]),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create($data);
        $user->companies()->sync($user->role === Role::User ? $request->input('companies', []) : []);

        return redirect()->route('admin.users.index')->with('status', "Đã tạo tài khoản {$user->email}.");
    }

    public function edit(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);

        return view('admin.users.form', [
            'user' => $user->load('companies'),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        $user->companies()->sync($user->role === Role::User ? $request->input('companies', []) : []);

        return redirect()->route('admin.users.index')->with('status', "Đã cập nhật {$user->email}.");
    }

    public function destroy(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);
        abort_if($user->is($request->user()), 422, 'Không thể tự xoá tài khoản của mình.');
        $user->delete();

        return redirect()->route('admin.users.index')->with('status', 'Đã xoá tài khoản.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $roles = array_map(fn (Role $r) => $r->value, $this->assignableRoles($request->user()));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)],
            'role' => ['required', Rule::in($roles)],
            'is_active' => ['boolean'],
            'companies' => ['array'],
            'companies.*' => ['integer', 'exists:companies,id'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        unset($data['companies']);

        return $data;
    }

    /** Manager chỉ tạo/sửa được người dùng thường; admin được tất cả. */
    private function assignableRoles(User $actor): array
    {
        return $actor->isAdmin() ? Role::cases() : [Role::User];
    }

    private function guardTarget(User $actor, User $target): void
    {
        abort_if(! $actor->isAdmin() && $target->isStaff() && ! $target->is($actor), 403, 'Quản lý chỉ sửa được tài khoản người dùng.');
    }
}
