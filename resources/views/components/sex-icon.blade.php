@props(['sex'])

@if ($sex === 'female')
    <svg {{ $attributes->merge(['class' => 'sex-icon', 'viewBox' => '0 0 24 24', 'aria-hidden' => 'true']) }}><circle cx="12" cy="9" r="5.2" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M12 14.2V22M8.3 18.4h7.4" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
@elseif ($sex === 'male')
    <svg {{ $attributes->merge(['class' => 'sex-icon', 'viewBox' => '0 0 24 24', 'aria-hidden' => 'true']) }}><circle cx="10" cy="14" r="5.2" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M13.8 10.2 20 4M14.6 4H20v5.4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
@else
    <svg {{ $attributes->merge(['class' => 'sex-icon', 'viewBox' => '0 0 24 24', 'aria-hidden' => 'true']) }}><path d="M9.2 9a2.9 2.9 0 1 1 4.1 2.6c-.8.4-1.3 1.1-1.3 2V15M12 18.5h.01" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
@endif
