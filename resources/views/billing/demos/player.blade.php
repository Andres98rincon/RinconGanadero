{{-- Demostración animada de un módulo, con la ventana de la app, el cursor y los pasos como subtítulos. --}}
<div class="md-player" data-ig-player data-autoplay data-steps="{{ count($demo['steps']) }}" data-step="1">
    <div class="ig-device ig-device-desktop md-device" aria-hidden="true">
        <div class="ig-screen">
            <div class="ig-window-bar"><i></i><i></i><i></i><span class="ig-url">🔒 {{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'rinconganadero.com' }}/{{ $demo['path'] }}</span></div>
            <div class="md-stage">
                @include('billing.demos.scenes.'.$demo['module'])
            </div>
            <span class="ig-finger"><span class="ig-ripple"></span></span>
        </div>
    </div>
    <ol class="ig-steps md-steps">
        @foreach ($demo['steps'] as $step)
            <li>
                <button type="button" data-ig-goto="{{ $loop->iteration }}">
                    <span class="ig-step-num">{{ $loop->iteration }}</span>
                    <span><strong>{{ $step['title'] }}</strong><small>{{ $step['text'] }}</small></span>
                    <i class="ig-step-bar"><i></i></i>
                </button>
            </li>
        @endforeach
    </ol>
</div>
