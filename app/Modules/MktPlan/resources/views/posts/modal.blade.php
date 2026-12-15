{{-- Nội dung popup một bài (nạp bằng fetch trên trang Lịch nội dung). --}}
@php($P = \App\Modules\MktPlan\Models\Post::class)
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@php($editable = $staff && $plan->isEditable())
@php($reviewing = ! $staff && in_array($plan->status, ['sent', 'changes'], true))
@php($openNotes = $comments->whereNull('resolved_at'))
<div class="flex items-center gap-3 px-5 h-14 border-b border-line shrink-0">
    <i class="ti {{ $P::CHANNELS[$post->channel]['icon'] }} text-lg text-ink-3"></i>
    <h2 id="post-title" class="font-semibold truncate">{{ $post->title ?: 'Bài chưa có chủ đề' }}</h2>
    @if ($plan->status !== 'draft')<span class="badge shrink-0 {{ $Cm::REVIEW[$post->review_status]['badge'] }}">{{ $Cm::REVIEW[$post->review_status]['label'] }}</span>@endif
    <button type="button" class="btn btn-ghost btn-icon ml-auto" @click="close()" aria-label="Đóng"><i class="ti ti-x"></i></button>
</div>

<div class="overflow-y-auto flex-1 min-h-0 grid lg:grid-cols-[minmax(0,1fr)_320px]">
    {{-- Cột trái: nội dung --}}
    <div class="p-5 min-w-0">
        <div class="flex flex-wrap gap-1.5 mb-4 text-xs">
            <span class="badge">{{ $post->publish_at->format('H:i · d/m/Y') }}</span>
            <span class="badge">{{ $P::FORMATS[$post->format]['label'] }}</span>
            <span class="badge">{{ $P::MIX[$post->mix] }}</span>
            <span class="badge">{{ strtoupper($post->funnel) }} · {{ $Cm::FUNNELS[$post->funnel]['label'] }}</span>
            <span class="badge">Khung {{ $P::FRAMEWORKS[$post->framework] }}</span>
            @if ($post->pillar)<span class="badge">{{ $post->pillar }}</span>@endif
            @if ($post->campaign)<span class="badge badge-accent">{{ $post->campaign->name }}</span>@endif
        </div>

        @if ($editable)
            <form id="post-form" method="POST" action="{{ route('mktplan.posts.update', [$plan, $post]) }}" @submit.prevent="save($event)" data-leave-guard class="space-y-4">
                @csrf @method('PUT')
                <div><label class="label" for="pf-title">Chủ đề</label><input class="input" id="pf-title" name="title" required maxlength="255" value="{{ $post->title }}"></div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="pf-at">Ngày giờ đăng</label><input class="input" type="datetime-local" id="pf-at" name="publish_at" required value="{{ $post->publish_at->format('Y-m-d\TH:i') }}"></div>
                    <div><label class="label" for="pf-format">Định dạng</label><select class="select" id="pf-format" name="format">@foreach ($P::FORMATS as $k => $f)<option value="{{ $k }}" @selected($post->format === $k)>{{ $f['label'] }}</option>@endforeach</select></div>
                    <div><label class="label" for="pf-mix">Loại bài</label><select class="select" id="pf-mix" name="mix">@foreach ($P::MIX as $k => $l)<option value="{{ $k }}" @selected($post->mix === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div><label class="label" for="pf-funnel">Phễu</label><select class="select" id="pf-funnel" name="funnel">@foreach ($Cm::FUNNELS as $k => $f)<option value="{{ $k }}" @selected($post->funnel === $k)>{{ $f['short'] }} · {{ $f['label'] }}</option>@endforeach</select></div>
                    <div><label class="label" for="pf-fw">Khung viết</label><select class="select" id="pf-fw" name="framework">@foreach ($P::FRAMEWORKS as $k => $l)<option value="{{ $k }}" @selected($post->framework === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div><label class="label" for="pf-camp">Chiến dịch</label><select class="select" id="pf-camp" name="campaign_id"><option value="">Không</option>@foreach ($plan->campaigns as $c)<option value="{{ $c->id }}" @selected($post->campaign_id === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                </div>
                <div><label class="label" for="pf-pillar">Trụ cột</label><input class="input" id="pf-pillar" name="pillar" list="pf-pillars" value="{{ $post->pillar }}"><datalist id="pf-pillars">@foreach ($plan->brief_snapshot['pillars'] ?? [] as $pl)<option value="{{ $pl['name'] }}">@endforeach</datalist></div>
                <div>
                    <label class="label" for="pf-body">Nội dung {{ $post->channel === 'blog' ? '(Markdown)' : '' }}</label>
                    <textarea class="input py-2 leading-relaxed {{ $post->channel === 'blog' ? 'min-h-[420px] font-mono text-[13px]' : 'min-h-[260px]' }}" id="pf-body" name="body">{{ $post->body }}</textarea>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    @if ($post->channel !== 'blog')<div><label class="label" for="pf-tags">Hashtag</label><input class="input" id="pf-tags" name="hashtags" value="{{ $post->hashtags }}"></div>@endif
                    <div><label class="label" for="pf-cta">CTA</label><input class="input" id="pf-cta" name="cta" value="{{ $post->cta }}"></div>
                    @if ($post->channel === 'blog')
                        <div><label class="label" for="pf-mt">Title SEO</label><input class="input" id="pf-mt" name="meta_title" maxlength="70" value="{{ $post->blog_meta['meta_title'] ?? '' }}"></div>
                        <div class="sm:col-span-2"><label class="label" for="pf-md">Meta description</label><input class="input" id="pf-md" name="meta_description" maxlength="200" value="{{ $post->blog_meta['meta_description'] ?? '' }}"></div>
                    @endif
                    <div class="sm:col-span-2"><label class="label" for="pf-vis">Mô tả hình ảnh / video</label><textarea class="input min-h-[60px] py-2" id="pf-vis" name="visual_brief">{{ $post->visual_brief }}</textarea></div>
                </div>
                @if (! empty($post->blog_meta['keyword']))<p class="text-xs text-ink-3">Từ khoá chính: <b>{{ $post->blog_meta['keyword'] }}</b></p>@endif
            </form>
        @else
            <article class="text-[14px] leading-relaxed whitespace-pre-line">{{ $post->body ?: 'Bài chưa có nội dung.' }}</article>
            @if ($post->hashtags)<p class="mt-3 text-[13px] text-accent">{{ $post->hashtags }}</p>@endif
            @if ($post->visual_brief)<p class="mt-4 text-[13px] text-ink-2"><span class="text-ink-3">Hình ảnh:</span> {{ $post->visual_brief }}</p>@endif
            @if (! empty($post->blog_meta['meta_title']))<p class="mt-2 text-[13px] text-ink-2"><span class="text-ink-3">Title SEO:</span> {{ $post->blog_meta['meta_title'] }}</p>@endif
        @endif
    </div>

    {{-- Cột phải: viết lại, góp ý, phiên bản --}}
    <aside class="p-5 border-t lg:border-t-0 lg:border-l border-line space-y-5 bg-surface-2/40">
        @if ($editable)
            <section x-data="{ note: '' }">
                <h3 class="font-semibold text-[13px] mb-2 flex items-center gap-1.5"><i class="ti ti-sparkles text-accent"></i>Viết lại bằng AI</h3>
                <textarea class="input min-h-[64px] py-2" x-model="note" placeholder="Muốn sửa gì? VD: ngắn hơn, bớt bán hàng, thêm ví dụ" aria-label="Ghi chú viết lại"></textarea>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <button type="button" class="btn btn-sm btn-primary" :disabled="busy" @click="rewrite(@js(route('mktplan.posts.rewrite', [$plan, $post])), note)"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-wand'"></i><span x-text="busy ? 'Đang viết…' : '{{ $post->hasDraft() ? 'Viết lại' : 'Viết nháp' }}'"></span></button>
                    @foreach ($openNotes as $cm)
                        <button type="button" class="btn btn-sm" :disabled="busy" title="{{ $cm->body }}" @click="rewrite(@js(route('mktplan.posts.rewrite', [$plan, $post])), @js('Góp ý của khách: '.$cm->body))"><i class="ti ti-message"></i>Theo góp ý {{ $loop->iteration }}</button>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($reviewing)
            <section x-data="{ changes: false, body: '' }">
                <h3 class="font-semibold text-[13px] mb-2">Duyệt bài</h3>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-sm {{ $post->review_status === 'approved' ? 'btn-primary' : '' }}" @click="postAction(@js(route('mktplan.plans.decide', $plan)), { target_type: 'post', target_id: {{ $post->id }}, decision: 'approved' })"><i class="ti ti-check"></i>Duyệt</button>
                    <button type="button" class="btn btn-sm" @click="changes = !changes"><i class="ti ti-message-exclamation"></i>Yêu cầu sửa</button>
                </div>
                <div x-show="changes" x-cloak class="mt-2">
                    <textarea class="input min-h-[64px] py-2" x-model="body" placeholder="Cần sửa gì?" aria-label="Cần sửa gì"></textarea>
                    <button type="button" class="btn btn-sm btn-primary mt-2" :disabled="!body.trim()" @click="postAction(@js(route('mktplan.plans.decide', $plan)), { target_type: 'post', target_id: {{ $post->id }}, decision: 'changes', body })">Gửi yêu cầu</button>
                </div>
            </section>
        @endif

        <section>
            <h3 class="font-semibold text-[13px] mb-2">Góp ý</h3>
            @include('mktplan::partials.comments', ['comments' => $comments, 'type' => 'post', 'id' => $post->id, 'ajax' => true])
        </section>

        @if ($staff && $post->versions->isNotEmpty())
            <section>
                <h3 class="font-semibold text-[13px] mb-2">Phiên bản ({{ $post->versions->count() }})</h3>
                <ul class="space-y-2">
                    @foreach ($post->versions as $v)
                        <li class="rounded-md border border-line bg-surface p-2.5 text-[12px]" x-data="{ show: false }">
                            <div class="flex items-center gap-2">
                                <span class="text-ink-3">{{ $v->created_at->format('H:i d/m') }}</span>
                                @if ($loop->first)<span class="badge badge-accent">Hiện tại</span>@endif
                                <button type="button" class="ml-auto text-accent hover:underline" @click="show = !show">Xem</button>
                                @if (! $loop->first && $editable)
                                    <button type="button" class="text-accent hover:underline" @click="restore(@js(route('mktplan.posts.restore', [$plan, $post, $v])))">Khôi phục</button>
                                @endif
                            </div>
                            <p class="mt-1 text-ink-2 line-clamp-2" title="{{ $v->note }}">{{ $v->note }}{{ $v->user ? ' · '.$v->user->name : '' }}</p>
                            <p x-show="show" x-cloak class="mt-2 whitespace-pre-line text-ink max-h-60 overflow-auto">{{ $v->body }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </aside>
</div>

@if ($editable)
    <div class="flex items-center gap-2 px-5 py-3 border-t border-line shrink-0">
        <button type="button" class="btn btn-ghost btn-danger" @click="destroy(@js(route('mktplan.posts.destroy', [$plan, $post])))"><i class="ti ti-trash"></i>Xoá bài</button>
        <button type="button" class="btn btn-ghost ml-auto" @click="close()">Đóng</button>
        <button form="post-form" class="btn btn-primary" :disabled="busy"><i class="ti ti-device-floppy"></i>Lưu</button>
    </div>
@endif
