{{-- 500: la tormenta tumbó un tramo de la cerca y una vaca ya encontró pasto al otro lado. --}}
<figure class="scene scene-fence" aria-hidden="true">
    <svg class="scene-rain" viewBox="0 0 900 600" preserveAspectRatio="xMidYMid slice" focusable="false"><g stroke="#8db4c9" stroke-width="2.5" stroke-linecap="round" opacity=".45">@foreach (range(0, 44) as $drop)<path d="M{{ ($drop * 173) % 900 }} {{ ($drop * 97) % 560 }}l-10 34"/>@endforeach</g></svg>
    <svg class="scene-land" viewBox="0 0 900 260" preserveAspectRatio="none" focusable="false"><path d="M0 70c150-46 270-22 420 6s310 22 480-34v218H0z" fill="#23523f"/><path d="M0 142c210-34 350-26 520-6s270 6 380-18v142H0z" fill="#2f6f4d"/></svg>
    <img class="scene-fence-cow" src="{{ asset('images/cattle/vaca.webp') }}" alt="" fetchpriority="high">
    <svg class="scene-fence-wires" viewBox="0 0 900 430" focusable="false">
        <g fill="none" stroke="#d3dbd6" stroke-width="4" stroke-linecap="round">
            <path d="M0 150 90 154 258 150M0 226 90 230 258 226M0 302 90 306 258 302"/>
            <path d="M694 150 840 154 900 152M694 226 840 230 900 228M694 302 840 306 900 304"/>
            <g class="scene-wire scene-wire-a"><path d="M258 150c54 4 92 40 112 96 8 24 32 22 30 2-2-16-22-14-20 2"/></g>
            <g class="scene-wire scene-wire-b"><path d="M258 226c40 8 62 50 74 104 6 24 30 18 26 0-4-14-20-10-18 4"/></g>
            <g class="scene-wire scene-wire-c"><path d="M694 150c-46 8-74 44-86 92-6 22-30 18-26-2 4-14 20-10 18 4"/></g>
            <path d="M258 302c60 30 100 70 168 78M694 302c-40 40-70 66-130 76"/>
        </g>
        <g fill="#9a7146"><rect x="76" y="92" width="30" height="312" rx="5"/><rect x="244" y="92" width="30" height="312" rx="5"/><rect x="680" y="92" width="30" height="312" rx="5"/><rect x="826" y="92" width="30" height="312" rx="5"/></g>
        <g class="scene-post" fill="#7f5a34"><path d="m430 396 190-72 12 27-190 73c-16 6-28-22-12-28Z"/></g>
        <g class="scene-fence-tag"><path d="M695 170v-16" stroke="#15241c" stroke-width="4"/><path d="M684 168h22c5 0 8 3 9 8l2 13c2 8 8 10 17 13 14 4 22 13 22 28v62c0 10-8 18-18 18h-86c-10 0-18-8-18-18v-62c0-15 8-24 22-28 9-3 15-5 17-13l2-13c1-5 4-8 9-8Z" fill="#f0b267" stroke="#15241c" stroke-width="5"/><circle cx="695" cy="186" r="7" fill="#15241c"/><text x="695" y="280" text-anchor="middle">{{ $status }}</text></g>
    </svg>
</figure>
