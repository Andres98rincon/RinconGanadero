@props(['type' => 'cow'])

@php
    /*
     * Silueta bovina de perfil (tipo cebú, con giba y orejas largas) que cambia según la categoría:
     * tamaño por edad, cuerpo más lleno para el gordo, huesos marcados para el descarte,
     * giba grande para el toro y cría al pie para la vaca parida.
     */
    $variants = [
        'calf' => ['scale' => 0.62, 'body' => 'M20 24c0-5 4-8 9-8h27c6 0 10 3 10 9v5c0 6-4 10-10 10H30c-6 0-10-4-10-10z', 'hump' => false, 'udder' => false, 'horns' => false],
        'steer' => ['scale' => 0.84, 'body' => 'M18 25c0-6 5-9 10-9h30c6 0 10 4 10 10v4c0 7-4 11-11 11H29c-7 0-11-5-11-11z', 'hump' => 'small', 'udder' => false, 'horns' => true],
        'heifer' => ['scale' => 0.86, 'body' => 'M18 25c0-6 5-9 10-9h30c6 0 10 4 10 10v4c0 7-4 11-11 11H29c-7 0-11-5-11-11z', 'hump' => 'small', 'udder' => 'small', 'horns' => true],
        'fat' => ['scale' => 1, 'body' => 'M16 26c0-8 6-12 13-12h28c8 0 12 5 12 12v4c0 9-5 13-13 13H29c-8 0-13-5-13-13z', 'hump' => 'small', 'udder' => false, 'horns' => true],
        'cow' => ['scale' => 1, 'body' => 'M17 25c0-6 5-10 11-10h30c7 0 11 4 11 11v4c0 8-5 12-12 12H29c-7 0-12-5-12-12z', 'hump' => 'small', 'udder' => 'large', 'horns' => true],
        'cow_calf' => ['scale' => 0.92, 'body' => 'M17 25c0-6 5-10 11-10h30c7 0 11 4 11 11v4c0 8-5 12-12 12H29c-7 0-12-5-12-12z', 'hump' => 'small', 'udder' => 'large', 'horns' => true],
        'cull' => ['scale' => 0.96, 'body' => 'M18 22l6-6 5 4 6-3h22c7 0 11 4 11 10v2c0 7-4 10-10 10H30c-7 0-12-4-12-11z', 'hump' => false, 'udder' => 'small', 'horns' => true],
        'bull' => ['scale' => 1.04, 'body' => 'M15 26c0-8 6-12 13-12h29c8 0 13 5 13 12v5c0 8-5 12-13 12H28c-8 0-13-5-13-12z', 'hump' => 'large', 'udder' => false, 'horns' => true],
    ];
    $variant = $variants[$type] ?? $variants['cow'];
    $scale = $variant['scale'];
    $offsetX = $type === 'cow_calf' ? 8 : 48 * (1 - $scale);
    $offsetY = 58 * (1 - $scale);
@endphp

<svg {{ $attributes->merge(['class' => 'cattle-icon cattle-icon-'.$type, 'viewBox' => '0 0 96 64', 'aria-hidden' => 'true', 'focusable' => 'false']) }}>
    <ellipse cx="48" cy="59" rx="34" ry="2.6" class="cattle-icon-shadow"/>
    <g transform="translate({{ round($offsetX, 2) }} {{ round($offsetY, 2) }}) scale({{ $scale }})" fill="currentColor">
        <path d="M19 22c-4 2-6 9-5 21l2 1c0-9 1-15 4-19z"/>
        <rect x="21" y="36" width="5.5" height="22" rx="2.4"/>
        <rect x="29" y="36" width="5.5" height="22" rx="2.4"/>
        <rect x="56" y="36" width="5.5" height="22" rx="2.4"/>
        <rect x="63" y="36" width="5.5" height="22" rx="2.4"/>
        <path d="{{ $variant['body'] }}"/>
        @if ($variant['hump'] === 'small')
            <path d="M57 17c1-5 5-7 9-5 2 1 2 4 1 6z"/>
        @elseif ($variant['hump'] === 'large')
            <path d="M53 17c1-9 9-12 15-8 3 2 3 6 1 10z"/>
        @endif
        <path d="M63 19c4-2 10-3 15-3 4 0 6 2 7 5l5 10c1 3-1 5-4 5h-5c-3 0-5-1-6-4l-1-2-5 3c-3 2-6 1-6-3z"/>
        <path d="M76 21c-4 1-7 5-7 10 4-1 7-4 8-8z"/>
        @if ($variant['horns'])
            <path d="M79 17c0-4 2-6 5-7-1 3-1 5 0 7z"/>
        @endif
        @if ($variant['udder'] === 'large')
            <path d="M36 41c0 4 3 7 7 7s7-3 7-7z"/>
        @elseif ($variant['udder'] === 'small')
            <path d="M38 41c0 3 2 4 5 4s5-1 5-4z"/>
        @endif
    </g>
    @if ($type === 'cow_calf')
        <g transform="translate(-4 28) scale(0.48)" fill="currentColor" class="cattle-icon-calf">
            <rect x="21" y="36" width="5.5" height="22" rx="2.4"/>
            <rect x="29" y="36" width="5.5" height="22" rx="2.4"/>
            <rect x="56" y="36" width="5.5" height="22" rx="2.4"/>
            <rect x="63" y="36" width="5.5" height="22" rx="2.4"/>
            <path d="M20 24c0-5 4-8 9-8h27c6 0 10 3 10 9v5c0 6-4 10-10 10H30c-6 0-10-4-10-10z"/>
            <path d="M63 19c4-2 10-3 15-3 4 0 6 2 7 5l5 10c1 3-1 5-4 5h-5c-3 0-5-1-6-4l-1-2-5 3c-3 2-6 1-6-3z"/>
            <path d="M76 21c-4 1-7 5-7 10 4-1 7-4 8-8z"/>
        </g>
    @endif
</svg>
