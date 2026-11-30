Xin chào {{ $user->name }},

{{ $resent ? 'Đây là thông tin đăng nhập mới vào dashboard marketing của bạn. Mật khẩu cũ (nếu có) không còn dùng được.' : 'Tài khoản xem dashboard marketing của bạn đã được tạo.' }}

Đăng nhập tại: {{ $loginUrl }}
Email: {{ $user->email }}
Mật khẩu: {{ $plainPassword }}
@if ($user->must_change_password)

Ở lần đăng nhập đầu tiên, bạn sẽ được yêu cầu đặt mật khẩu mới.
@endif

Email này chứa mật khẩu, vui lòng không chuyển tiếp.
— {{ config('app.name') }}
