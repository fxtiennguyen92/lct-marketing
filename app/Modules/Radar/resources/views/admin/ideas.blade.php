@extends('radar::admin.layout', ['title' => 'Ý tưởng'])
@section('radar')
<form method="GET" class="flex flex-wrap items-end gap-2 mb-4">
    <div><label class="label">Công ty</label><select class="select min-w-[200px]" name="company_id"><option value="">Tất cả</option>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected(($filters['company_id'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div><label class="label">Trạng thái</label><select class="select" name="status"><option value="">Tất cả</option><option value="draft" @selected(($filters['status'] ?? '') === 'draft')>Nháp</option><option value="used" @selected(($filters['status'] ?? '') === 'used')>Đã dùng</option><option value="skipped" @selected(($filters['status'] ?? '') === 'skipped')>Bỏ qua</option></select></div>
    <div><label class="label">Tạo bởi</label><select class="select" name="origin"><option value="">Tất cả</option><option value="radar" @selected(($filters['origin'] ?? '') === 'radar')>Radar (theo lô)</option><option value="web" @selected(($filters['origin'] ?? '') === 'web')>Web (viết lại)</option></select></div>
    <button class="btn">Lọc</button>
</form>
<div class="grid lg:grid-cols-2 gap-4">
@forelse ($ideas as $idea)
    @include('radar::partials.idea-card', ['idea' => $idea, 'showCompany' => true, 'actions' => false])
@empty
    <div class="card p-8 text-center text-ink-2 lg:col-span-2">Chưa có ý tưởng nào.</div>
@endforelse
</div>
<div class="mt-4">{{ $ideas->links() }}</div>
@endsection
