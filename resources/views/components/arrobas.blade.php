@props(['kg'])

@php
    $arrobasLabel = \App\Services\WeightUnits::arrobasLabel($kg);
@endphp

@if ($arrobasLabel !== null && (float) $kg > 0)
    <span {{ $attributes->merge(['class' => 'arroba-tag', 'title' => '1 arroba = 12,5 kg']) }}>{{ $arrobasLabel }}</span>
@endif
