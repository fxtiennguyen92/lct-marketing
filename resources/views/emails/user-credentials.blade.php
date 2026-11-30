<!DOCTYPE html>
<html lang="vi">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ config('app.name') }}</title></head>
<body style="margin:0;padding:0;background:#f3f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#0a1022">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f9;padding:32px 12px">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e3e7ef;border-radius:12px">
<tr><td style="padding:28px 28px 8px">
    <div style="font-size:17px;font-weight:600;letter-spacing:-.01em">Licor<span style="color:#5e6782;font-weight:500">Marketing</span></div>
</td></tr>
<tr><td style="padding:8px 28px 4px">
    <p style="margin:0 0 12px;font-size:15px">Xin chào {{ $user->name }},</p>
    <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#3b4460">
        @if ($resent)
            Đây là thông tin đăng nhập mới vào dashboard marketing của bạn. Mật khẩu cũ (nếu có) không còn dùng được.
        @else
            Tài khoản xem dashboard marketing của bạn đã được tạo. Dùng thông tin dưới đây để đăng nhập.
        @endif
    </p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f8fb;border:1px solid #e3e7ef;border-radius:8px;font-size:14px">
        <tr><td style="padding:12px 16px 4px;color:#5e6782;width:110px">Đăng nhập tại</td><td style="padding:12px 16px 4px"><a href="{{ $loginUrl }}" style="color:#0891b2">{{ $loginUrl }}</a></td></tr>
        <tr><td style="padding:4px 16px;color:#5e6782">Email</td><td style="padding:4px 16px;font-weight:600">{{ $user->email }}</td></tr>
        <tr><td style="padding:4px 16px 12px;color:#5e6782">Mật khẩu</td><td style="padding:4px 16px 12px;font-weight:600;font-family:ui-monospace,Menlo,Consolas,monospace;letter-spacing:.04em">{{ $plainPassword }}</td></tr>
    </table>
    @if ($user->must_change_password)
        <p style="margin:14px 0 0;font-size:13px;line-height:1.6;color:#3b4460">Ở lần đăng nhập đầu tiên, bạn sẽ được yêu cầu đặt mật khẩu mới.</p>
    @endif
</td></tr>
<tr><td style="padding:20px 28px 8px">
    <a href="{{ $loginUrl }}" style="display:inline-block;background:#0891b2;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:10px 18px;border-radius:8px">Đăng nhập</a>
</td></tr>
<tr><td style="padding:16px 28px 26px;font-size:12px;line-height:1.6;color:#8a93ab">
    Email này chứa mật khẩu, vui lòng không chuyển tiếp. Nếu bạn không chờ email này, hãy bỏ qua.
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
