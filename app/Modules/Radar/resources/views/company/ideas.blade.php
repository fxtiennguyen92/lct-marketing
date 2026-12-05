@extends('layouts.company', ['title' => 'Ý tưởng nội dung'])
@section('page')
@include('radar::company.header', ['heading' => 'Ý tưởng nội dung', 'sub' => 'Ý tưởng làm được ngay từ các trend phù hợp: kịch bản, câu mở đầu, caption, hashtag.'])

<div class="segmented mb-4">
    @foreach (['' => 'Đang dùng được', 'used' => 'Đã dùng', 'skipped' => 'Đã bỏ qua'] as $k => $label)
        <a href="{{ route('radar.company.ideas', array_filter(['status' => $k])) }}" class="px-3 h-7 inline-flex items-center rounded-md text-[13px] {{ (string) $status === $k ? 'bg-surface text-ink shadow-sm' : 'text-ink-2' }}">{{ $label }}</a>
    @endforeach
</div>
<div class="grid xl:grid-cols-2 gap-4">
    @forelse ($ideas as $idea)
        @include('radar::partials.idea-card', ['idea' => $idea, 'actions' => true, 'canRewrite' => $canRewrite])
    @empty
        <div class="card p-8 text-center text-ink-2 text-[13px] xl:col-span-2">Chưa có ý tưởng.</div>
    @endforelse
</div>
<div class="mt-4">{{ $ideas->links() }}</div>
@endsection
