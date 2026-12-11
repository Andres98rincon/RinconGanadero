@extends('layouts.auth')

@section('title', 'Confirma tu correo')

@section('content')
    <div class="auth-heading">
        <span class="auth-icon" aria-hidden="true">✉️</span>
        <span class="eyebrow">Último paso</span>
        <h2>Confirma tu correo</h2>
        <p>
            Te enviamos un correo de {{ config('app.name') }} a <strong>{{ auth()->user()->email }}</strong>.
            Abre el enlace del mensaje para activar tu cuenta. Si no lo ves, revisa la carpeta de spam o promociones.
        </p>
    </div>

    @if (session('status') === 'verification-link-sent')
        <div class="auth-status" role="status">Listo: te enviamos un enlace nuevo. Puede tardar unos minutos en llegar.</div>
    @endif

    <form class="auth-form" method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="button button-primary auth-submit" type="submit">Reenviar el correo <span aria-hidden="true">→</span></button>
    </form>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="auth-back-link" type="submit" style="border: 0; background: none; padding: 0; cursor: pointer; font-family: inherit;">← Usar otro correo o salir</button>
    </form>
@endsection
