@props(['id' => 'gyr'])

{{-- Silueta de cabeza de ganado Gyr: frente muy abombada, cuernos gruesos curvados hacia abajo y orejas largas
     en forma de hoja que cuelgan por debajo del morro con la punta enroscada. Se "llena" de abajo hacia arriba. --}}
<svg {{ $attributes->merge(['class' => 'gyr-loader', 'viewBox' => '0 0 120 120', 'aria-hidden' => 'true', 'focusable' => 'false']) }}>
    <defs>
        <g id="{{ $id }}-side">
            <path d="M42 25c-8-5-18-4-22 2-3 4-2 9 2 9 2 0 3-2 5-3 4-2 9-2 15-1z"/>
            <path d="M40 41C27 40 15 50 11 67c-4 16-1 30 6 37 3 3 8 2 8-2 0-3-3-5-3-9 0-9 5-18 10-26 4-7 8-15 8-26z"/>
        </g>
        <g id="{{ $id }}-head">
            <use href="#{{ $id }}-side"/>
            <use href="#{{ $id }}-side" transform="matrix(-1 0 0 1 120 0)"/>
            <path d="M60 12c15 0 25 9 25 22 0 7-3 13-6 18-3 6-4 13-4 21 0 6 1 11 3 15 2 6 1 12-4 15-4 3-9 4-14 4s-10-1-14-4c-5-3-6-9-4-15 2-4 3-9 3-15 0-8-1-15-4-21-3-5-6-11-6-18 0-13 10-22 25-22z"/>
        </g>
        <clipPath id="{{ $id }}-fill">
            <rect class="gyr-loader-level" x="0" y="0" width="120" height="120"/>
        </clipPath>
        <linearGradient id="{{ $id }}-gold" x1="0" y1="1" x2="0" y2="0">
            <stop offset="0" stop-color="#d38c4e"/>
            <stop offset="1" stop-color="#ffd89a"/>
        </linearGradient>
    </defs>
    <use href="#{{ $id }}-head" class="gyr-loader-base"/>
    <use href="#{{ $id }}-head" fill="url(#{{ $id }}-gold)" clip-path="url(#{{ $id }}-fill)"/>
</svg>
