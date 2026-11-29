{{-- Lỗi hiện tại chỗ (cần đọc và sửa). Thông báo thành công hiện dạng toast tự ẩn, xem partials/toasts. --}}
@if ($errors->any())
    <div class="mb-4 flex items-start gap-2 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft" role="alert">
        <i class="ti ti-alert-circle mt-0.5 text-danger"></i>
        <div>@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    </div>
@endif
