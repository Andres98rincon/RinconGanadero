@extends('legal.layout')

@section('title', 'Términos y condiciones de uso')
@section('kicker', 'Condiciones del servicio')
@section('description', 'Las reglas para usar la plataforma: qué ofrecemos, qué esperamos de ti, cómo funcionan los planes y a quién pertenece tu información.')

@section('toc')
    <li><a href="#aceptacion">Aceptación</a></li>
    <li><a href="#servicio">El servicio</a></li>
    <li><a href="#cuenta">Tu cuenta y tus usuarios</a></li>
    <li><a href="#planes">Planes, pagos y pruebas</a></li>
    <li><a href="#informacion">Tu información es tuya</a></li>
    <li><a href="#uso">Uso permitido</a></li>
    <li><a href="#estimaciones">Cálculos y recomendaciones</a></li>
    <li><a href="#disponibilidad">Disponibilidad</a></li>
    <li><a href="#responsabilidad">Responsabilidad</a></li>
    <li><a href="#terminacion">Cierre de la cuenta</a></li>
    <li><a href="#cambios">Cambios y ley aplicable</a></li>
@endsection

@section('content')
    @php($legal = config('legal'))

    <div class="lg-summary">
        <strong>En pocas palabras</strong>
        <ul>
            <li>Te damos una herramienta para administrar tu ganadería desde el celular o el computador.</li>
            <li>Tú eres el dueño de la información que registras y puedes descargarla cuando quieras.</li>
            <li>Si un pago se vence, no pierdes tus datos: la cuenta queda en solo lectura hasta que te pongas al día.</li>
            <li>Los cálculos y alertas son una ayuda: las decisiones sanitarias deben consultarse con un profesional.</li>
        </ul>
    </div>

    <section id="aceptacion">
        <h2>1. Aceptación</h2>
        <p>Estos términos regulan el uso de {{ config('app.name') }} (la «plataforma»), ofrecida por <b>{{ $legal['company'] }}</b>. Al crear una cuenta, aceptar una invitación o usar la plataforma, declaras que eres mayor de edad, que tienes capacidad para obligarte y que aceptas estos términos y la <a href="{{ route('legal.privacy') }}">política de privacidad</a>. Si actúas en nombre de una empresa o ganadería, declaras que tienes facultad para aceptarlos en su nombre.</p>
    </section>

    <section id="servicio">
        <h2>2. El servicio</h2>
        <p>La plataforma permite registrar y consultar información de fincas, potreros, animales, sanidad, reproducción, producción de leche, pesajes, movimientos y finanzas, y genera reportes, alertas, recordatorios y resúmenes. Algunas funciones dependen del plan contratado. Podemos mejorar, cambiar o retirar funciones; si retiramos una función importante incluida en tu plan, te avisaremos con anticipación.</p>
    </section>

    <section id="cuenta">
        <h2>3. Tu cuenta y tus usuarios</h2>
        <ul>
            <li>Debes dar información verdadera y mantenerla actualizada.</li>
            <li>Eres responsable de guardar tu contraseña y de lo que se haga con tu cuenta. Te recomendamos activar la verificación en dos pasos.</li>
            <li>El administrador de la cuenta puede invitar usuarios y decidir a qué fincas y funciones accede cada uno. Responde por el uso que hagan esos usuarios.</li>
            <li>Si sospechas que alguien entró a tu cuenta sin permiso, cambia la contraseña y avísanos de inmediato.</li>
        </ul>
    </section>

    <section id="planes">
        <h2>4. Planes, pagos y pruebas</h2>
        <ul>
            <li>Los planes, sus precios, límites (fincas, animales, usuarios) y módulos incluidos son los que se muestran en <b>Mi plan</b> al momento de contratar.</li>
            <li>Algunos planes incluyen un periodo de prueba gratis. Al terminar, para seguir usando las funciones del plan debes pagarlo.</li>
            <li>Los pagos se hacen por los medios que indica la plataforma. Cuando se requiere, el pago se confirma al revisar el comprobante que adjuntas.</li>
            <li>Te avisaremos antes de que venza tu plan. Si el pago se vence, después de los avisos la cuenta pasa a <b>solo lectura</b>: puedes consultar y descargar tu información, pero no registrar ni cambiar datos hasta renovar. Si la mora continúa, la cuenta puede suspenderse; aun así, podrás entrar a tu perfil, a tu plan y a soporte, y descargar tus datos.</li>
            <li>Los precios pueden cambiar; los cambios no afectan el periodo que ya pagaste y te avisaremos antes de que apliquen.</li>
            <li>Salvo que la ley disponga otra cosa, los periodos ya iniciados no son reembolsables.</li>
        </ul>
    </section>

    <section id="informacion">
        <h2>5. Tu información es tuya</h2>
        <p>La información que registras (fincas, animales, fotos, producción, finanzas, etc.) te pertenece. Solo nos autorizas a guardarla, procesarla y mostrarla para prestarte el servicio, como explica la <a href="{{ route('legal.privacy') }}">política de privacidad</a>.</p>
        <p>El administrador de la cuenta puede descargar en cualquier momento toda la información en un archivo de Excel desde <b>Mi perfil → Privacidad y tus datos</b>.</p>
        <p>La plataforma, su diseño, su código, sus marcas y sus contenidos propios pertenecen a {{ $legal['company'] }} o a sus licenciantes. Te damos un permiso de uso personal, no exclusivo e intransferible mientras tu cuenta esté vigente.</p>
    </section>

    <section id="uso">
        <h2>6. Uso permitido</h2>
        <p>Te comprometes a no:</p>
        <ul>
            <li>Usar la plataforma para actividades ilegales, para registrar animales o bienes de los que no tengas derecho a disponer, o para engañar a terceros.</li>
            <li>Intentar entrar a cuentas, fincas o información de otros, o saltarte los permisos y límites del plan.</li>
            <li>Atacar, sobrecargar, copiar o hacer ingeniería inversa de la plataforma, o usar robots para extraer información.</li>
            <li>Subir archivos con virus o contenido ofensivo, o que vulneren derechos de otras personas.</li>
        </ul>
        <p>Si incumples estas reglas podemos limitar o suspender la cuenta, avisándote cuando sea posible.</p>
    </section>

    <section id="estimaciones">
        <h2>7. Cálculos y recomendaciones</h2>
        <p>La plataforma ofrece cálculos y ayudas como el peso estimado por foto, las dosis sugeridas de medicamentos, la predicción de celos y partos, las alertas del hato, el clima y los precios de referencia del ganado. Son <b>aproximaciones</b> basadas en los datos registrados y en fuentes externas, y pueden tener errores.</p>
        <p>No reemplazan una báscula, el criterio de un médico veterinario ni la asesoría de un profesional. Antes de aplicar un medicamento o tomar una decisión sanitaria o comercial importante, verifica la información con un profesional.</p>
    </section>

    <section id="disponibilidad">
        <h2>8. Disponibilidad</h2>
        <p>Trabajamos para que la plataforma esté disponible siempre, pero puede haber interrupciones por mantenimiento, fallas de proveedores, de internet o causas ajenas a nosotros. La función sin conexión te permite seguir registrando y sincronizar después. Hacemos copias de seguridad periódicas, y te recomendamos descargar tu información de vez en cuando.</p>
    </section>

    <section id="responsabilidad">
        <h2>9. Responsabilidad</h2>
        <p>En la medida en que la ley lo permita, no respondemos por pérdidas indirectas, lucro cesante, ni por decisiones tomadas solo con base en los cálculos de la plataforma, ni por la información que tú o tus usuarios registren de forma incorrecta. Nada de lo anterior limita los derechos que te reconoce el Estatuto del Consumidor (Ley 1480 de 2011) cuando te sea aplicable.</p>
    </section>

    <section id="terminacion">
        <h2>10. Cierre de la cuenta</h2>
        <p>Puedes dejar de usar la plataforma cuando quieras y pedirnos que cerremos tu cuenta y borremos tu información, escribiéndonos o por el módulo de soporte. Antes de hacerlo, descarga tus datos. Podemos conservar lo que la ley nos obligue a guardar (por ejemplo, registros de pagos y facturación).</p>
    </section>

    <section id="cambios">
        <h2>11. Cambios y ley aplicable</h2>
        <p>Podemos actualizar estos términos. Si los cambios son importantes, te avisaremos en la plataforma o por correo antes de que entren en vigencia; si sigues usando la plataforma después de esa fecha, se entiende que los aceptas. Estos términos se rigen por las leyes de la República de Colombia.</p>
    </section>
@endsection
