@if ($trend->stage)<span class="badge {{ $trend->stageTone() ? 'badge-'.$trend->stageTone() : '' }}">{{ $trend->stageLabel() }}</span>@else<span class="text-ink-3">—</span>@endif
