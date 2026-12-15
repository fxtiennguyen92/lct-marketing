{{-- Bảng KPI theo giai đoạn × kênh (lựa chọn "Có KPI"). Ô nhập gắn vào form #kpi-form. --}}
@php($kpis = $plan->kpis ?? [])
@php($periods = collect($plan->periods())->keyBy('key'))
<section class="card p-5" id="kpis" x-data="{ rows: @js(array_values($kpis)), add() { this.rows.push({ period: @js(array_key_first($periods->all())), channel: @js($channels[0] ?? 'facebook'), metric: '', baseline: null, target: null }); this.$nextTick(() => this.$el.dispatchEvent(new Event('input', { bubbles: true }))) } }">
    <div class="flex items-center gap-2 mb-3">
        <div>
            <h2 class="font-semibold text-[15px]">KPI theo giai đoạn</h2>
            <p class="text-xs text-ink-3">Mức hiện tại lấy từ số liệu đã kết nối (30 ngày gần nhất) nếu có.</p>
        </div>
        @if ($editable)
            <button type="button" class="btn btn-sm ml-auto" @click="add()"><i class="ti ti-plus"></i>Thêm KPI</button>
            <button form="kpi-form" class="btn btn-sm btn-primary"><i class="ti ti-device-floppy"></i>Lưu KPI</button>
        @endif
    </div>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>Giai đoạn</th><th>Kênh</th><th>Chỉ số</th><th class="text-right">Hiện tại</th><th class="text-right">Mục tiêu</th>@if ($editable)<th></th>@endif</tr></thead>
            <tbody>
                @if ($editable)
                    <template x-for="(r, i) in rows" :key="i">
                        <tr>
                            <td><select class="select w-auto" form="kpi-form" :name="`kpis[${i}][period]`" x-model="r.period">@foreach ($periods as $k => $p)<option value="{{ $k }}">{{ $k }} · {{ $p['from']->format('m') }}–{{ $p['to']->format('m/Y') }}</option>@endforeach</select></td>
                            <td><select class="select w-auto" form="kpi-form" :name="`kpis[${i}][channel]`" x-model="r.channel">@foreach ($channels as $c)<option value="{{ $c }}">{{ $C[$c]['label'] ?? $c }}</option>@endforeach</select></td>
                            <td><input class="input min-w-[200px]" form="kpi-form" :name="`kpis[${i}][metric]`" x-model="r.metric" aria-label="Chỉ số"></td>
                            <td><input class="input num w-28 text-right" type="number" min="0" step="any" form="kpi-form" :name="`kpis[${i}][baseline]`" x-model="r.baseline" aria-label="Hiện tại"></td>
                            <td><input class="input num w-28 text-right" type="number" min="0" step="any" form="kpi-form" :name="`kpis[${i}][target]`" x-model="r.target" aria-label="Mục tiêu"></td>
                            <td><button type="button" class="btn btn-ghost btn-icon" @click="rows.splice(i, 1); $el.closest('section').dispatchEvent(new Event('input', { bubbles: true }))" aria-label="Xoá KPI"><i class="ti ti-x"></i></button></td>
                        </tr>
                    </template>
                    <tr x-show="!rows.length"><td colspan="6" class="text-ink-3">Chưa có KPI.</td></tr>
                @else
                    @forelse ($kpis as $k)
                        <tr>
                            <td class="whitespace-nowrap">{{ $periods[$k['period']]['label'] ?? $k['period'] }}</td>
                            <td>{{ $C[$k['channel']]['label'] ?? $k['channel'] }}</td>
                            <td>{{ $k['metric'] }}</td>
                            <td class="text-right num">{{ $k['baseline'] !== null ? number_format($k['baseline'], 0, ',', '.') : '—' }}</td>
                            <td class="text-right num font-medium">{{ $k['target'] !== null ? number_format($k['target'], 0, ',', '.') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-ink-3">Chưa có KPI.</td></tr>
                    @endforelse
                @endif
            </tbody>
        </table>
    </div>
</section>
