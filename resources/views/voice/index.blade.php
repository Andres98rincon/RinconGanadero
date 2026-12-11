@extends('layouts.app')

@section('title', 'Registro por voz')

@section('content')
    <div class="vc-app" data-voice-app
        data-interpret-url="{{ route('voice.interpret') }}"
        data-lot-animals-url="{{ route('voice.lot.animals') }}"
        data-lot-entry-url="{{ route('voice.lot.entry') }}"
        data-today="{{ today()->toDateString() }}"
        data-speak="false">

        <section class="vc-stage" aria-labelledby="vc-title">
            <div class="vc-aurora" aria-hidden="true"></div>
            <div class="vc-stage-text">
                <span class="eyebrow">Manos ocupadas, registro listo</span>
                <h1 id="vc-title">Registro por voz</h1>
                <p>Toca el micrófono y di lo que pasó. Te mostramos lo que entendimos para que lo confirmes antes de guardar.</p>
            </div>

            <button class="vc-mic" type="button" data-voice-mic aria-label="Hablar">
                <span class="vc-ring" aria-hidden="true"></span>
                <span class="vc-ring vc-ring-2" aria-hidden="true"></span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4M8 22h8"/></svg>
            </button>
            <p class="vc-status" data-voice-status role="status" aria-live="polite">Toca el micrófono para empezar.</p>
            <p class="vc-transcript" data-voice-transcript aria-live="polite"></p>

            <form class="vc-text" data-voice-text-form data-no-loader>
                <input class="control" type="text" maxlength="500" placeholder="…o escribe: «la 214 pesó 412 kilos»" aria-label="Escribe lo que quieres registrar" autocomplete="off">
                <button class="button button-primary" type="submit">Interpretar</button>
            </form>

            <div class="vc-chips" aria-label="Ejemplos">
                @foreach (['Lucera parió una hembra hoy, chapeta 515', 'Pesé la 214, 412 kilos', 'Canela dio 12 litros en la mañana y 8 en la tarde', 'Inseminé a Canela con el toro Tornado', 'Palpé a la 305, preñada de 3 meses', 'Vacuné a la 214 contra aftosa', 'Pesé el lote 2'] as $example)
                    <button class="vc-chip" type="button" data-voice-example>{{ $example }}</button>
                @endforeach
            </div>
        </section>

        <div class="vc-result" data-voice-result aria-live="polite" hidden></div>

        <section class="vc-history" data-voice-history hidden aria-labelledby="vc-history-title">
            <h2 id="vc-history-title">Guardado en esta sesión</h2>
            <ol></ol>
        </section>

        <details class="vc-help">
            <summary>¿Qué puedo dictar?</summary>
            <ul>
                <li><strong>Partos:</strong> «Lucera parió un macho ayer, chapeta 516, parto asistido» · gemelos: «parió gemelas».</li>
                <li><strong>Reproducción:</strong> «Canela está en celo», «inseminé a la 305 con pajilla 1234», «le echamos el toro Tornado a Mona», «palpé a la 305, vacía», «la 214 abortó».</li>
                <li><strong>Pesajes:</strong> «pesé la 214, 412 kilos» o «pesé el lote 2» para dictar todo el lote seguido.</li>
                <li><strong>Leche:</strong> «Lucera dio 12 litros en la mañana y 8 en la tarde».</li>
                <li><strong>Sanidad:</strong> «vacuné a la 214 contra aftosa, refuerzo en 6 meses», «desparasité a Canela con ivermectina», «le apliqué penicilina a la 305».</li>
                <li><strong>Fechas:</strong> «hoy», «ayer», «antier», «el lunes», «hace 3 días», «el 5 de diciembre». Nunca se guardan fechas futuras.</li>
            </ul>
        </details>
    </div>
@endsection
