<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreferenceController extends Controller
{
    /**
     * Lưu bảng màu. Chỉ lưu cho người dùng thường (khách hàng);
     * admin/manager đổi để xem thử thì không lưu.
     */
    public function palette(Request $request)
    {
        $data = $request->validate(['palette' => ['required', Rule::in(User::PALETTES)]]);
        $user = $request->user();

        if ($user->isStaff()) {
            return response()->json(['saved' => false]);
        }

        $user->update(['palette' => $data['palette']]);

        return response()->json(['saved' => true]);
    }
}
