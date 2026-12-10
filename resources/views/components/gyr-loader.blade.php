@props(['id' => 'gyr'])

{{-- Cabeza real de ganado Gyr (foto recortada, sin fondo) que asiente mientras gira el aro de carga. --}}
<img {{ $attributes->merge(['id' => $id, 'class' => 'gyr-loader', 'src' => asset('images/cattle/gir-cabeza.webp'), 'alt' => '', 'aria-hidden' => 'true', 'decoding' => 'async']) }}>
