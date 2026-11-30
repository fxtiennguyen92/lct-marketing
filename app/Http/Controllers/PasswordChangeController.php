<?php

namespace App\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/** Trang bắt buộc đặt mật khẩu mới khi tài khoản có must_change_password (xem EnsurePasswordChanged). */
class PasswordChangeController extends Controller
{
    public function edit(Request $request)
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('dashboard');
        }

        return view('auth.change-password');
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'password' => [
                'required', 'confirmed', Password::min(8),
                function (string $attribute, mixed $value, Closure $fail) use ($user) {
                    if (Hash::check((string) $value, $user->password)) {
                        $fail('Mật khẩu mới phải khác mật khẩu tạm được cấp.');
                    }
                },
            ],
        ]);

        $user->forceFill(['password' => $validated['password'], 'must_change_password' => false])->save();

        return redirect()->intended(route('dashboard'))->with('status', 'Đã đặt mật khẩu mới.');
    }
}
