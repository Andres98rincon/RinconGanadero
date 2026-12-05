@props(['forecast', 'compact' => false])

@if ($forecast)
    <div {{ $attributes->merge(['class' => 'heat-forecast heat-'.$forecast['status'].($compact ? ' is-compact' : '')]) }}>
        <span class="heat-forecast-icon" aria-hidden="true">{{ ['in_window' => '🔥', 'upcoming' => '🗓️', 'confirm' => '🔎', 'overdue' => '⚠️'][$forecast['status']] ?? '🗓️' }}</span>
        <div>
            <strong>{{ $forecast['label'] }}</strong>
            <span>
                @if ($forecast['status'] === 'confirm' || $forecast['status'] === 'overdue')
                    {{ $forecast['basis'] }}
                @else
                    {{ $forecast['expected_on']->translatedFormat('l d \d\e F') }} · vigilar del {{ $forecast['window_start']->format('d/m') }} al {{ $forecast['window_end']->format('d/m') }}
                @endif
            </span>
            @unless ($compact)
                <small>{{ $forecast['status'] === 'confirm' || $forecast['status'] === 'overdue' ? '' : $forecast['basis'].'. ' }}{{ $forecast['advice'] }}</small>
            @endunless
        </div>
    </div>
@endif
