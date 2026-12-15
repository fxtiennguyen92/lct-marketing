{{--
    Điền nhanh brief: (1) AI đọc website, số liệu kênh, câu trả lời của khách → điền vào ô còn trống trên form (chưa lưu);
    (2) link brief gửi khách tự điền. Tham số: $brief, $invites, $aiReady
--}}
<section class="card p-5 mb-5" id="assist">
    <div class="grid gap-6 lg:grid-cols-2">
        <div>
            <h2 class="font-semibold text-[15px] flex items-center gap-2"><i class="ti ti-sparkles text-accent"></i>AI điền sẵn</h2>
            <p class="text-[13px] text-ink-2 mt-1">Đọc website, trang blog, số liệu Facebook và Search Console đã kết nối, câu trả lời khách gửi qua link brief. Chỉ điền vào ô còn trống, chưa lưu: xem lại rồi bấm "Lưu brief".</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-sm btn-primary" @click="suggest(@js(route('mktplan.brief.suggest')))" :disabled="suggesting" @disabled(! $aiReady)>
                    <i class="ti" :class="suggesting ? 'ti-loader-2 animate-spin' : 'ti-sparkles'"></i><span x-text="suggesting ? 'Đang đọc và soạn gợi ý…' : 'Điền sẵn bằng AI'">Điền sẵn bằng AI</span>
                </button>
                @unless ($aiReady)<span class="text-xs text-warning"><i class="ti ti-alert-triangle"></i> Chưa có API key Gemini.</span>@endunless
            </div>
            <p class="mt-2 text-xs text-ink-3" x-show="suggestInfo" x-text="suggestInfo" x-cloak></p>

            <div x-show="suggestedPersonas.length" x-cloak class="mt-4 rounded-md bg-surface-2 p-3">
                <p class="text-[13px] font-medium">Persona AI gợi ý</p>
                <ul class="mt-2 space-y-2">
                    <template x-for="(p, i) in suggestedPersonas" :key="p.name">
                        <li class="flex items-center gap-2 text-[13px]">
                            <i class="ti ti-user-circle text-ink-3"></i><span class="truncate" x-text="p.name"></span>
                            <button type="button" class="btn btn-sm ml-auto" @click="addSuggestedPersona(i, @js(route('mktplan.personas.store')))"><i class="ti ti-plus"></i>Thêm</button>
                        </li>
                    </template>
                </ul>
            </div>
        </div>

        <div class="lg:border-l lg:border-line lg:pl-6">
            <h2 class="font-semibold text-[15px] flex items-center gap-2"><i class="ti ti-send text-accent"></i>Link brief cho khách</h2>
            <p class="text-[13px] text-ink-2 mt-1">Khách tự trả lời 6 câu chỉ họ biết (khách hàng thật, vì sao chọn họ, điều cấm kỵ…), không cần đăng nhập, hạn 14 ngày.</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-sm" @click="createInvite(@js(route('mktplan.invites.store')))" :disabled="inviting"><i class="ti ti-link-plus"></i>Tạo link mới</button>
            </div>
            <div x-show="inviteUrl" x-cloak class="mt-3 flex gap-2">
                <input class="input" readonly :value="inviteUrl" aria-label="Link brief" @focus="$el.select()">
                <button type="button" class="btn btn-sm shrink-0" @click="navigator.clipboard.writeText(inviteUrl); window.toast('Đã chép link.')"><i class="ti ti-copy"></i>Chép</button>
            </div>

            @if ($invites->isNotEmpty())
                <ul class="mt-4 space-y-2">
                    @foreach ($invites as $inv)
                        <li class="rounded-md border border-line p-3 text-[13px]">
                            <div class="flex items-center gap-2">
                                @if ($inv->submitted_at)
                                    <span class="badge {{ $inv->merged_at ? '' : 'badge-accent' }}">{{ $inv->merged_at ? 'Đã chèn vào brief' : 'Khách đã trả lời' }}</span>
                                    <span class="text-xs text-ink-3">{{ $inv->respondent ? $inv->respondent.' · ' : '' }}{{ $inv->submitted_at->format('H:i d/m') }}</span>
                                @elseif ($inv->isOpen())
                                    <span class="badge">Chờ khách</span><span class="text-xs text-ink-3">hết hạn {{ $inv->expires_at->format('d/m') }}</span>
                                    <button type="button" class="ml-auto text-xs text-accent hover:underline" @click="navigator.clipboard.writeText(@js(route('mktplan.invite.show', $inv))); window.toast('Đã chép link.')">Chép link</button>
                                @else
                                    <span class="badge">Hết hạn</span>
                                @endif
                            </div>
                            @if ($inv->submitted_at)
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-accent text-xs">Xem câu trả lời</summary>
                                    <dl class="mt-2 space-y-2">
                                        @foreach (\App\Modules\MktPlan\Models\BriefInvite::QUESTIONS as $k => $q)
                                            @if (filled($inv->answers[$k] ?? null))
                                                <div><dt class="text-xs text-ink-3">{{ $q['label'] }}</dt><dd class="whitespace-pre-line">{{ $inv->answers[$k] }}</dd></div>
                                            @endif
                                        @endforeach
                                    </dl>
                                    <button type="button" class="btn btn-sm mt-3" @click="insertAnswers(@js($inv->answers), @js(collect(\App\Modules\MktPlan\Models\BriefInvite::QUESTIONS)->map(fn ($q) => $q['merge'])->all()), @js(route('mktplan.invites.merged', $inv->id)))">
                                        <i class="ti ti-arrow-bar-to-down"></i>Chèn vào brief
                                    </button>
                                    <p class="help">Thêm vào cuối các ô Điểm khác biệt, Không được nói, Ưu đãi, Mùa cao điểm (chưa lưu). Câu "khách hàng thật" dùng khi AI gợi ý persona.</p>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</section>
