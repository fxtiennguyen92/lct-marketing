@extends('radar::admin.layout', ['title' => 'Thử nghiệm'])
@section('radar')
<div class="grid lg:grid-cols-[1fr_1.4fr] gap-5" x-data="radarLab({ score: '{{ route('radar.admin.lab.score') }}', ideas: '{{ route('radar.admin.lab.ideas') }}' })">
    <section class="card p-4 self-start">
        <h2 class="font-semibold text-[14px]">Hồ sơ giả định</h2>
        <p class="text-[13px] text-ink-2 mb-3">Thử radar với một doanh nghiệp bất kỳ, kể cả ngành chưa có khách. Dùng trend đang có trên web, gọi AI trực tiếp (ghi vào Nhật ký AI).</p>
        @unless ($hasKey)<div class="mb-3 rounded-md px-3 py-2 text-[13px] bg-warning-soft">Chưa có API key Anthropic. Nhập ở <a class="text-accent hover:underline" href="{{ route('radar.admin.config') }}">Cấu hình</a>.</div>@endunless
        <form x-ref="form" class="space-y-3" @submit.prevent="score()">
            <div><label class="label">Ngành</label><select class="select" name="industry_id"><option value="">Mọi ngành</option>@foreach ($industries as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select></div>
            <div><label class="label">Ngách</label><input class="input" name="niche" placeholder="Tiệm bánh kem sinh nhật"></div>
            <div><label class="label">Sản phẩm chính</label><textarea class="input h-auto py-2" rows="2" name="products" placeholder="Bánh kem bắp, bánh kem trái cây, giao trong 2 giờ"></textarea></div>
            <div><label class="label">Điểm khác biệt</label><input class="input" name="usp" placeholder="Ít ngọt, nguyên liệu tươi"></div>
            <div><label class="label">Khách hàng mục tiêu</label><input class="input" name="audience" placeholder="Nữ 22–35 tuổi, dân văn phòng"></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Khu vực</label><input class="input" name="region" placeholder="Đà Nẵng"></div>
                <div><label class="label">Giọng thương hiệu</label><input class="input" name="brand_voice" placeholder="Vui vẻ, gần gũi"></div>
            </div>
            <div><label class="label">Năng lực sản xuất nội dung</label><input class="input" name="production_capacity" placeholder="1 người quay bằng điện thoại, ngại lên hình"></div>
            <div><label class="label">Yêu cầu thêm khi tạo ý tưởng</label><input class="input" name="extra" placeholder="Tuỳ chọn"></div>
            <input type="hidden" name="limit" value="20">
            <button class="btn btn-primary" :disabled="busy !== ''"><i class="ti" :class="busy === 'score' ? 'ti-loader-2 animate-spin' : 'ti-target-arrow'"></i>Chấm điểm 20 trend nổi bật</button>
        </form>
    </section>

    <div class="space-y-5 min-w-0">
        <p class="text-[13px] text-danger" x-show="error" x-cloak x-text="error"></p>
        <section class="card overflow-x-auto" x-show="rows.length" x-cloak>
            <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Kết quả chấm điểm</h3></header>
            <table class="table">
                <thead><tr><th>Trend</th><th>Giai đoạn</th><th class="text-right">Liên quan</th><th class="text-right">Phù hợp</th><th class="text-right">Điểm</th><th>Lý do</th><th></th></tr></thead>
                <tbody>
                <template x-for="r in rows" :key="r.trend_id">
                    <tr>
                        <td class="font-medium" x-text="r.label"></td>
                        <td class="text-[13px]" x-text="r.stage"></td>
                        <td class="text-right num" x-text="r.relevance"></td>
                        <td class="text-right num" x-text="r.fit"></td>
                        <td class="text-right num font-semibold" x-text="r.score"></td>
                        <td class="text-[13px] text-ink-2 max-w-[320px]"><span x-text="r.reason"></span> <span class="text-warning" x-show="r.risk" x-text="'Rủi ro: ' + r.risk"></span></td>
                        <td class="text-right"><button type="button" class="btn btn-sm" :disabled="busy !== ''" @click="makeIdeas(r.trend_id)"><i class="ti" :class="busy === 'ideas-' + r.trend_id ? 'ti-loader-2 animate-spin' : 'ti-bulb'"></i>Ý tưởng</button></td>
                    </tr>
                </template>
                </tbody>
            </table>
        </section>
        <section x-ref="ideas" x-show="ideas.length" x-cloak>
            <h3 class="font-semibold text-[14px] mb-2">Ý tưởng cho: <span x-text="ideasFor"></span></h3>
            <div class="grid gap-3">
                <template x-for="(i, idx) in ideas" :key="idx">
                    <article class="card p-4 text-[13px] space-y-1.5">
                        <h4 class="font-semibold text-[14px]" x-text="i.title"></h4>
                        <div class="text-xs text-ink-3" x-text="[i.channel, i.format].filter(Boolean).join(' · ')"></div>
                        <p><span class="text-ink-3">Mở đầu:</span> <span x-text="i.hook"></span></p>
                        <p class="whitespace-pre-line" x-text="i.script"></p>
                        <p class="whitespace-pre-line text-ink-2" x-text="i.caption"></p>
                        <p class="text-accent" x-text="(i.hashtags || []).map(h => '#' + h.replace(/^#/, '')).join(' ')"></p>
                    </article>
                </template>
            </div>
        </section>
    </div>
</div>

<section class="card p-4 mt-6">
    <h2 class="font-semibold text-[14px] mb-1">Gửi lệnh cho radar</h2>
    <p class="text-[13px] text-ink-2 mb-3">Radar chạy ở chế độ lắng nghe (<code>radar daemon</code> hoặc <code>radar listen</code>) sẽ nhận lệnh trong khoảng 1 phút.</p>
    <form method="POST" action="{{ route('radar.admin.commands.store') }}" class="flex flex-wrap items-end gap-2">
        @csrf
        <div><label class="label">Lệnh</label><select class="select" name="type">@foreach (\App\Modules\Radar\Models\Command::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Nguồn (với lệnh thu thập)</label><select class="select" name="collector"><option value="">Tất cả nguồn đang bật</option>@foreach ($collectors as $c)<option value="{{ $c }}">{{ config("radar.sources.{$c}.label") }}</option>@endforeach</select></div>
        <label class="flex items-center gap-1.5 text-[13px] h-9"><input type="checkbox" name="force" value="1">Bắt buộc chạy lại (kể cả kế hoạch đã có)</label>
        <button class="btn btn-primary"><i class="ti ti-send"></i>Gửi lệnh</button>
    </form>
    <table class="table mt-4">
        <thead><tr><th>#</th><th>Lệnh</th><th>Tham số</th><th>Người gửi</th><th>Trạng thái</th><th>Gửi lúc</th><th>Kết quả</th></tr></thead>
        <tbody>
        @forelse ($commands as $c)
            <tr>
                <td class="num">{{ $c->id }}</td>
                <td class="text-[13px]">{{ \App\Modules\Radar\Models\Command::TYPES[$c->type] ?? $c->type }}</td>
                <td class="text-xs text-ink-2">{{ $c->params ? json_encode($c->params, JSON_UNESCAPED_UNICODE) : '' }}</td>
                <td class="text-[13px]">{{ $c->requester?->name }}</td>
                <td><span class="badge {{ ['done' => 'badge-success', 'failed' => 'badge-danger', 'claimed' => 'badge-accent'][$c->status] ?? '' }}">{{ $c->status }}</span></td>
                <td class="text-[13px] text-ink-2 whitespace-nowrap">{{ $c->created_at->format('d/m H:i') }}</td>
                <td class="text-xs text-ink-2 max-w-[320px] truncate" title="{{ $c->result ? json_encode($c->result, JSON_UNESCAPED_UNICODE) : '' }}">{{ $c->result ? json_encode($c->result, JSON_UNESCAPED_UNICODE) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-ink-2 py-6">Chưa có lệnh nào.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
