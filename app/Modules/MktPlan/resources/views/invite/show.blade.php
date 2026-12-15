{{-- Trang công khai: khách tự điền brief qua link (không cần đăng nhập). --}}
<!DOCTYPE html>
<html lang="vi" data-palette="{{ \App\Models\User::DEFAULT_PALETTE }}">
<head>
    @include('partials.head', ['title' => 'Brief marketing · '.$company->name])
    <meta name="robots" content="noindex, nofollow">
</head>
<body class="min-h-screen">
<main class="max-w-2xl mx-auto px-4 py-8 sm:py-12">
    <div class="flex items-center gap-3 mb-6">
        <x-company-logo :company="$company" :size="36" />
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight truncate">Brief marketing · {{ $company->name }}</h1>
            <p class="text-[13px] text-ink-2">Giúp chúng tôi hiểu đúng doanh nghiệp của bạn để lập kế hoạch marketing sát nhất.</p>
        </div>
        <span class="ml-auto"><x-theme-toggle /></span>
    </div>

    @if ($invite->submitted_at)
        <div class="card p-6 text-center">
            <i class="ti ti-circle-check text-3xl text-success"></i>
            <h2 class="mt-2 font-semibold">Cảm ơn bạn đã gửi brief</h2>
            <p class="mt-1 text-[13px] text-ink-2">Đã nhận lúc {{ $invite->submitted_at->format('H:i d/m/Y') }}. Đội ngũ marketing sẽ dùng thông tin này để lập kế hoạch.</p>
        </div>
    @elseif (! $invite->isOpen())
        <div class="card p-6 text-center">
            <i class="ti ti-clock-x text-3xl text-ink-3"></i>
            <h2 class="mt-2 font-semibold">Link đã hết hạn</h2>
            <p class="mt-1 text-[13px] text-ink-2">Vui lòng liên hệ người phụ trách để nhận link mới.</p>
        </div>
    @else
        @include('partials.flash')
        <form method="POST" action="{{ route('mktplan.invite.submit', $invite) }}" class="space-y-4" x-data="busyForm" @submit="submit" data-leave-guard>
            @csrf
            <p class="text-[13px] text-ink-2">Không bắt buộc trả lời hết. Viết tự nhiên như đang kể, không cần trau chuốt. Link dùng được đến {{ $invite->expires_at->format('d/m/Y') }} và chỉ gửi được một lần.</p>
            @foreach (\App\Modules\MktPlan\Models\BriefInvite::QUESTIONS as $key => $q)
                <div class="card p-4">
                    <label class="label text-[14px] font-medium text-ink" for="a-{{ $key }}">{{ $loop->iteration }}. {{ $q['label'] }}</label>
                    @if ($q['hint'])<p class="help -mt-1 mb-2">{{ $q['hint'] }}</p>@endif
                    <textarea class="input min-h-[90px] py-2" id="a-{{ $key }}" name="answers[{{ $key }}]" maxlength="3000">{{ old("answers.{$key}") }}</textarea>
                </div>
            @endforeach
            <div class="card p-4">
                <label class="label" for="respondent">Người trả lời (tuỳ chọn)</label>
                <input class="input" id="respondent" name="respondent" value="{{ old('respondent') }}" maxlength="120" placeholder="Tên, chức vụ">
            </div>
            <x-submit-button><i class="ti ti-send"></i>Gửi brief</x-submit-button>
        </form>
    @endif
    <p class="mt-8 text-xs text-ink-3 text-center">{{ config('app.name') }}</p>
</main>
@include('partials.toasts')
</body>
</html>
