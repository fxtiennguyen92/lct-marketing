@if (session('status'))
    <div class="mb-4 flex items-start gap-2 rounded-md border border-line bg-surface px-3 py-2.5 text-[13px]" role="status">
        <i class="ti ti-circle-check mt-0.5" style="color:var(--success)"></i><span>{{ session('status') }}</span>
    </div>
@endif
@if ($errors->any())
    <div class="mb-4 flex items-start gap-2 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft" role="alert">
        <i class="ti ti-alert-circle mt-0.5 text-danger"></i>
        <div>@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    </div>
@endif
