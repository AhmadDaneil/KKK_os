<section class="printing-day-progress" data-tone="{{ $printingProgress['tone'] }}" aria-label="{{ __('ui.printing_progress') }}">
    <div class="printing-day-heading">
        <strong>{{ __('ui.printing_progress') }}</strong>
        <span>{{ $printingProgress['day'] > 0 ? __('ui.printing_working_day', ['day' => $printingProgress['day']]) : __('ui.printing_waiting') }}</span>
    </div>
    <div
        class="printing-day-track"
        role="progressbar"
        aria-label="{{ __('ui.printing_progress') }}"
        aria-valuemin="0"
        aria-valuemax="14"
        aria-valuenow="{{ min($printingProgress['day'], 14) }}"
        aria-valuetext="{{ $printingProgress['day'] > 0 ? __('ui.printing_working_day', ['day' => $printingProgress['day']]) : __('ui.printing_waiting') }}"
    ><span style="left: {{ $printingProgress['percentage'] }}%"></span></div>
    <div class="printing-day-footer">
        <small>{{ __('ui.printing_target') }}</small>
        <div class="printing-day-legend" aria-hidden="true">
            <span class="is-red">1–4</span>
            <span class="is-yellow">5–10</span>
            <span class="is-green">11–14</span>
        </div>
    </div>
    @if ($printingProgress['day'] > 14)
        <p class="printing-day-overdue">{{ __('ui.printing_overdue') }}</p>
    @endif
</section>
