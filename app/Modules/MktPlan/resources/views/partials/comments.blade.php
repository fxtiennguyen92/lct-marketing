{{--
    Luồng góp ý cho một mục (kế hoạch / chiến dịch / bài). Khách và Quản lý đều bình luận; Quản lý đánh dấu đã xử lý.
    Tham số: $plan, $comments (Collection), $type ('plan'|'campaign'|'post'), $id (null với plan), $ajax (gửi bằng fetch trong popup)
--}}
@php($staff = auth()->user()->isStaff())
@php($ajax = $ajax ?? false)
<div class="space-y-2">
    @forelse ($comments as $cm)
        <div class="rounded-md px-3 py-2 text-[13px] {{ $cm->resolved_at ? 'bg-surface-2 text-ink-3' : ($cm->is_client ? 'bg-warning-soft' : 'bg-surface-2') }}">
            <div class="flex items-center gap-2 text-xs">
                <span class="font-medium {{ $cm->resolved_at ? '' : 'text-ink' }}">{{ $cm->user?->name ?? 'Đã xoá' }}</span>
                <span class="text-ink-3">{{ $cm->is_client ? 'Khách' : 'Quản lý' }} · {{ $cm->created_at->format('H:i d/m') }}</span>
                @if ($cm->resolved_at)<span class="badge badge-success">Đã xử lý</span>@endif
                @if ($staff)
                    @if ($ajax)
                        <button type="button" class="ml-auto text-accent hover:underline" @click="postAction(@js(route('mktplan.comments.resolve', [$plan, $cm])), {})">{{ $cm->resolved_at ? 'Mở lại' : 'Đã xử lý' }}</button>
                    @else
                        <form method="POST" action="{{ route('mktplan.comments.resolve', [$plan, $cm]) }}" class="ml-auto">@csrf
                            <button class="text-accent hover:underline">{{ $cm->resolved_at ? 'Mở lại' : 'Đã xử lý' }}</button>
                        </form>
                    @endif
                @endif
            </div>
            <p class="mt-1 whitespace-pre-line {{ $cm->resolved_at ? 'line-through decoration-ink-3/40' : '' }}">{{ $cm->body }}</p>
        </div>
    @empty
        <p class="text-xs text-ink-3">Chưa có góp ý.</p>
    @endforelse

    @if ($plan->status !== 'draft' || $staff)
        @if ($ajax)
            <div class="flex gap-2 pt-1" x-data="{ body: '' }">
                <textarea class="input min-h-[38px] py-2" rows="1" x-model="body" placeholder="{{ $staff ? 'Trả lời / ghi chú…' : 'Góp ý chỗ cần sửa…' }}" aria-label="Góp ý"></textarea>
                <button type="button" class="btn btn-sm shrink-0 self-start" :disabled="!body.trim()" @click="postAction(@js(route('mktplan.plans.comments.store', $plan)), { target_type: @js($type), target_id: @js($id), body }); body = ''"><i class="ti ti-send"></i>Gửi</button>
            </div>
        @else
            <form method="POST" action="{{ route('mktplan.plans.comments.store', $plan) }}" class="flex gap-2 pt-1" data-leave-guard>@csrf
                <input type="hidden" name="target_type" value="{{ $type }}">
                @if ($id)<input type="hidden" name="target_id" value="{{ $id }}">@endif
                <textarea class="input min-h-[38px] py-2" rows="1" name="body" required maxlength="3000" placeholder="{{ $staff ? 'Trả lời / ghi chú…' : 'Góp ý chỗ cần sửa…' }}" aria-label="Góp ý"></textarea>
                <button class="btn btn-sm shrink-0 self-start"><i class="ti ti-send"></i>Gửi</button>
            </form>
        @endif
    @endif
</div>
