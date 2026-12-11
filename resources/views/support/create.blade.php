@extends('layouts.app')

@section('title', 'Nueva solicitud')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('support.index') }}">Soporte y PQR</a> / Nueva solicitud</div>
            <h1>Nueva solicitud</h1>
            <p class="page-subtitle">Cuéntanos con detalle qué pasó o qué necesitas. Recibirás un número de radicado.</p>
        </div>
    </div>

    <form class="form-layout" method="POST" action="{{ route('support.store') }}">
        @csrf
        <section class="form-panel">
            <div class="field-grid">
                <div class="field">
                    <label for="type">Tipo *</label>
                    <select class="control" id="type" name="type" required>
                        @foreach (\App\Models\SupportTicket::TYPES as $type => $label)
                            <option value="{{ $type }}" @selected(old('type', request('tipo', 'soporte')) === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="priority">Prioridad *</label>
                    <select class="control" id="priority" name="priority" required>
                        @foreach (\App\Models\SupportTicket::PRIORITIES as $priority => $label)
                            <option value="{{ $priority }}" @selected(old('priority', 'normal') === $priority)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="subject">Asunto *</label>
                <input class="control" id="subject" name="subject" value="{{ old('subject') }}" maxlength="150" required>
                @error('subject')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field">
                <label for="body">Detalle *</label>
                <textarea class="control" id="body" name="body" rows="7" maxlength="5000" required>{{ old('body') }}</textarea>
                @error('body')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-actions">
                <a class="button button-secondary" href="{{ route('support.index') }}">Cancelar</a>
                <button class="button button-primary" type="submit">Radicar solicitud</button>
            </div>
        </section>
    </form>
@endsection
