<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Mail\UserCredentials;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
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
            'mailReady' => self::mailReady(),
        ]);
    }

    /**
     * Tạo tài khoản. Mật khẩu: tự đặt hoặc tạo tự động. Nút "Tạo và gửi email" gửi ngay thông tin đăng nhập;
     * nút "Tạo" thì hiện mật khẩu tự tạo một lần để quản trị viên tự gửi.
     */
    public function store(Request $request)
    {
        $data = $this->validated($request);
        $generated = $request->input('password_mode', 'auto') === 'auto';
        $plain = $generated ? User::generatePassword() : $data['password'];
        $data['password'] = $plain;
        $data['must_change_password'] = $request->boolean('must_change_password');

        $user = User::create($data);
        $user->companies()->sync($user->role === Role::User ? $request->input('companies', []) : []);

        if ($request->boolean('send')) {
            $error = $this->deliverCredentials($user, $plain);

            return $error
                ? redirect()->route('admin.users.index')
                    ->with('credentials', ['email' => $user->email, 'password' => $plain])
                    ->withErrors(['mail' => "Đã tạo {$user->email} nhưng không gửi được email: {$error}"])
                : redirect()->route('admin.users.index')->with('status', "Đã tạo tài khoản và gửi email đăng nhập tới {$user->email}.");
        }

        $redirect = redirect()->route('admin.users.index')->with('status', "Đã tạo tài khoản {$user->email}.");

        return $generated ? $redirect->with('credentials', ['email' => $user->email, 'password' => $plain]) : $redirect;
    }

    /**
     * Gửi lại thông tin đăng nhập cho người chưa đăng nhập lần nào (không áp dụng cho quản trị viên).
     * Mật khẩu không lưu dạng đọc được nên phải tạo mật khẩu tạm mới và bắt đổi ở lần đăng nhập đầu.
     */
    public function resendCredentials(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);
        abort_if($user->isAdmin(), 403, 'Không gửi lại thông tin cho tài khoản quản trị.');
        abort_unless($user->hasNeverLoggedIn(), 422, 'Người dùng này đã đăng nhập, hãy dùng "Quên mật khẩu".');

        $plain = User::generatePassword();
        $user->forceFill(['password' => $plain, 'must_change_password' => true])->save();
        $error = $this->deliverCredentials($user, $plain, resent: true);

        return $error
            ? back()->with('credentials', ['email' => $user->email, 'password' => $plain])
                ->withErrors(['mail' => "Không gửi được email tới {$user->email}: {$error}"])
            : back()->with('status', "Đã gửi lại thông tin đăng nhập tới {$user->email}.");
    }

    public function edit(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);

        return view('admin.users.form', [
            'user' => $user->load('companies'),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'roles' => $this->assignableRoles($request->user()),
            'mailReady' => self::mailReady(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $data['must_change_password'] = $request->boolean('must_change_password');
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
            // Tạo mới: chỉ bắt buộc khi chọn "Tự đặt mật khẩu"
            'password' => [$user ? 'nullable' : 'required_if:password_mode,manual', 'nullable', Password::min(8)],
            'password_mode' => ['nullable', Rule::in(['auto', 'manual'])],
            'role' => ['required', Rule::in($roles)],
            'is_active' => ['boolean'],
            'companies' => ['array'],
            'companies.*' => ['integer', 'exists:companies,id'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        unset($data['companies'], $data['password_mode']);

        return $data;
    }

    /** Gửi email thông tin đăng nhập. Trả về null nếu thành công, hoặc thông báo lỗi. */
    private function deliverCredentials(User $user, string $plain, bool $resent = false): ?string
    {
        try {
            Mail::to($user->email)->send(new UserCredentials($user, $plain, $resent));
            $user->forceFill(['credentials_sent_at' => now()])->save();

            return null;
        } catch (\Throwable $e) {
            Log::warning('Gửi email thông tin đăng nhập thất bại', ['user' => $user->id, 'error' => $e->getMessage()]);

            return mb_strimwidth($e->getMessage(), 0, 160, '…');
        }
    }

    /** Máy chủ gửi mail đã cấu hình chưa (MAIL_MAILER=log/array thì email không tới người nhận). */
    public static function mailReady(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true);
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
