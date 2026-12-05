@props(['label', 'amount', 'icon' => null])

@php
    $value = (float) $amount;
    $formatted = ($value < 0 ? '−' : '').'$'.number_format(abs($value), 0, ',', '.');
    $sizeClass = match (true) {
        mb_strlen($formatted) > 12 => 'is-long',
        mb_strlen($formatted) > 9 => 'is-medium',
        default => '',
    };
@endphp

<div {{ $attributes->merge(['class' => 'stat stat-money '.$sizeClass]) }} @if ($icon) data-icon="{{ $icon }}" @endif>
    <span class="stat-label">{{ $label }}</span>
    <strong class="stat-value">{{ $formatted }}</strong>
    <small class="stat-words">{{ \Illuminate\Support\Str::ucfirst(\App\Services\SpanishNumberWords::pesos($value)) }}</small>
</div>
