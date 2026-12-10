@props(['type' => 'cow'])

@php
    /*
     * Foto real recortada (sin fondo) del tipo de animal de cada categoría de precio.
     * Fotos libres de Wikimedia Commons; los créditos están en public/images/cattle/CREDITOS.txt.
     */
    $photos = [
        'calf' => 'ternero',
        'steer' => 'novillo-levante',
        'fat' => 'novillo-gordo',
        'heifer' => 'novilla',
        'cow' => 'vaca',
        'cow_calf' => 'vaca-parida',
        'cull' => 'vaca-descarte',
        'bull' => 'toro',
    ];
    $photo = $photos[$type] ?? $photos['cow'];
@endphp

<img {{ $attributes->merge(['class' => 'cattle-icon cattle-icon-'.$type, 'src' => asset('images/cattle/'.$photo.'.webp'), 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async']) }}>
