@extends('legal.layout')

@section('title', 'Política de privacidad y tratamiento de datos')
@section('kicker', 'Habeas Data · Ley 1581 de 2012')
@section('description', 'Cómo recogemos, usamos, guardamos y protegemos tus datos personales y la información de tu ganadería.')

@section('toc')
    <li><a href="#responsable">Quién es el responsable</a></li>
    <li><a href="#datos">Qué datos recogemos</a></li>
    <li><a href="#finalidades">Para qué los usamos</a></li>
    <li><a href="#terceros">Con quién los compartimos</a></li>
    <li><a href="#cookies">Cookies y almacenamiento local</a></li>
    <li><a href="#seguridad">Cómo los protegemos</a></li>
    <li><a href="#conservacion">Cuánto tiempo los guardamos</a></li>
    <li><a href="#derechos">Tus derechos</a></li>
    <li><a href="#procedimiento">Cómo ejercer tus derechos</a></li>
    <li><a href="#menores">Menores de edad</a></li>
    <li><a href="#cambios">Cambios y vigencia</a></li>
@endsection

@section('content')
    @php($legal = config('legal'))

    <div class="lg-summary">
        <strong>En pocas palabras</strong>
        <ul>
            <li>La información de tu ganadería es <b>tuya</b>: puedes descargarla completa cuando quieras.</li>
            <li><b>No vendemos</b> tus datos ni los usamos para publicidad.</li>
            <li>Solo los compartimos con los proveedores necesarios para que la plataforma funcione.</li>
            <li>Puedes conocer, corregir o pedir que borremos tus datos escribiéndonos.</li>
        </ul>
    </div>

    <section id="responsable">
        <h2>1. Quién es el responsable</h2>
        <p><b>{{ $legal['company'] }}</b>{{ $legal['tax_id'] ? ', identificado con '.$legal['tax_id'].',' : '' }} es el responsable del tratamiento de los datos personales que se recogen a través de {{ config('app.name') }} (la «plataforma»), en cumplimiento de la Ley Estatutaria 1581 de 2012, el Decreto 1377 de 2013 (compilado en el Decreto 1074 de 2015) y demás normas colombianas de protección de datos. Los datos de contacto están al final de este documento.</p>
    </section>

    <section id="datos">
        <h2>2. Qué datos recogemos</h2>
        <ul>
            <li><b>Datos de registro y contacto:</b> nombre, correo electrónico, teléfono, nombre de la ganadería o empresa, nombre y municipio de la finca, y la contraseña (guardada cifrada; nadie puede leerla).</li>
            <li><b>Datos de Google:</b> si entras con Google, recibimos tu nombre, correo e identificador de cuenta. No recibimos tu contraseña de Google.</li>
            <li><b>Información de tu operación:</b> lo que registras en la plataforma, como fincas (ubicación, linderos y datos catastrales), potreros, animales y sus fotos, pesajes, sanidad, reproducción, producción de leche, compras, ventas, traslados, finanzas y recordatorios.</li>
            <li><b>Datos de pago:</b> el plan contratado, los pagos reportados y los comprobantes que adjuntas. No guardamos números de tarjetas.</li>
            <li><b>Datos técnicos:</b> dirección IP, tipo de navegador o dispositivo, fecha y hora de acceso, y un registro de actividad (bitácora) de las acciones hechas en la cuenta, por seguridad y auditoría.</li>
            <li><b>Registro de tu autorización:</b> la fecha, la versión de estos documentos y la dirección IP desde la que los aceptaste.</li>
        </ul>
        <p>No pedimos datos sensibles (como origen racial, salud de las personas, creencias u orientación política). Si los escribes en campos libres, como notas u observaciones, lo haces de forma voluntaria.</p>
    </section>

    <section id="finalidades">
        <h2>3. Para qué los usamos</h2>
        <ul>
            <li>Crear y administrar tu cuenta, confirmar tu correo y permitirte entrar de forma segura, incluida la verificación en dos pasos.</li>
            <li>Prestar el servicio: guardar, organizar y mostrar la información de tu ganadería, generar reportes, alertas, resúmenes y cálculos.</li>
            <li>Enviarte avisos propios del servicio: recordatorios del calendario, alertas del hato, resumen semanal, notificaciones del navegador y avisos de tu plan o pagos. Puedes elegir qué avisos recibir en la sección de Notificaciones.</li>
            <li>Gestionar tu plan, tus pagos y la facturación.</li>
            <li>Atender tus solicitudes de soporte.</li>
            <li>Proteger la plataforma: prevenir accesos indebidos, fraude y abuso, y llevar la bitácora de auditoría.</li>
            <li>Mejorar la plataforma con estadísticas de uso agregadas, que no identifican a nadie.</li>
            <li>Cumplir obligaciones legales y atender requerimientos de autoridades competentes.</li>
        </ul>
        <p>No vendemos, alquilamos ni cedemos tus datos a terceros, y no los usamos para publicidad.</p>
    </section>

    <section id="terceros">
        <h2>4. Con quién los compartimos</h2>
        <p>Para que la plataforma funcione nos apoyamos en proveedores (encargados del tratamiento) que solo usan los datos para prestarnos su servicio y bajo deberes de confidencialidad:</p>
        <ul>
            <li><b>Alojamiento web y bases de datos</b>, donde se guarda la información y sus copias de seguridad.</li>
            <li><b>Servicio de envío de correos</b>, para las confirmaciones, recordatorios y resúmenes.</li>
            <li><b>Google</b>, solo si eliges entrar con tu cuenta de Google.</li>
            <li><b>Servicios de clima y mapas</b> (Open-Meteo, OpenStreetMap/Nominatim, IGAC y Esri): reciben la ubicación o dirección de la finca para mostrar el clima, el mapa y los datos catastrales. No reciben tu nombre ni tu correo.</li>
            <li><b>Servicios de notificaciones del navegador</b>, si activas los avisos en tu celular o computador.</li>
        </ul>
        <p>Algunos de estos proveedores pueden guardar la información en servidores fuera de Colombia. En esos casos exigimos niveles adecuados de protección, de acuerdo con la ley.</p>
        <p>Dentro de tu cuenta, los usuarios que el administrador invite pueden ver la información de las fincas a las que tienen acceso, según los permisos que se les asignen.</p>
    </section>

    <section id="cookies">
        <h2>5. Cookies y almacenamiento local</h2>
        <p>Usamos solo las cookies <b>necesarias</b> para que funcione la plataforma: mantener tu sesión abierta y proteger los formularios. No usamos cookies de publicidad ni de seguimiento de terceros.</p>
        <p>Para que puedas trabajar sin señal en el potrero, la plataforma guarda en tu dispositivo una copia de la información que necesitas y lo que registras sin conexión, hasta que se sincroniza. También guarda preferencias como el tema claro u oscuro. Al cerrar sesión en un dispositivo compartido, te recomendamos borrar los datos del navegador.</p>
    </section>

    <section id="seguridad">
        <h2>6. Cómo los protegemos</h2>
        <ul>
            <li>Conexión cifrada (HTTPS) entre tu dispositivo y la plataforma.</li>
            <li>Contraseñas cifradas, verificación en dos pasos opcional y bloqueo temporal ante intentos repetidos de entrada.</li>
            <li>Cada cuenta solo ve su propia información, y cada usuario solo las fincas y funciones que le permitieron.</li>
            <li>Copias de seguridad automáticas y registro de actividad.</li>
        </ul>
        <p>Ningún sistema es infalible. Si detectamos un incidente que afecte tus datos, te avisaremos y avisaremos a la Superintendencia de Industria y Comercio cuando corresponda.</p>
    </section>

    <section id="conservacion">
        <h2>7. Cuánto tiempo los guardamos</h2>
        <ul>
            <li>La información de tu cuenta, mientras la cuenta esté activa y durante el tiempo necesario para cumplir obligaciones legales, contables o atender reclamaciones.</li>
            <li>Las cuentas creadas que nunca confirman su correo se retiran a los 7 días.</li>
            <li>La bitácora de actividad se conserva 30 días.</li>
            <li>Las copias de seguridad se conservan por un periodo limitado y luego se eliminan automáticamente.</li>
        </ul>
        <p>Antes de cerrar tu cuenta puedes descargar toda tu información desde <b>Mi perfil → Privacidad y tus datos</b>.</p>
    </section>

    <section id="derechos">
        <h2>8. Tus derechos</h2>
        <p>Como titular de los datos tienes derecho a:</p>
        <ul>
            <li><b>Conocer, actualizar y rectificar</b> tus datos. Muchos los puedes cambiar tú mismo desde tu perfil.</li>
            <li><b>Pedir prueba</b> de la autorización que nos diste.</li>
            <li><b>Saber cómo</b> hemos usado tus datos.</li>
            <li><b>Revocar</b> la autorización o <b>pedir que borremos</b> tus datos, siempre que no exista un deber legal o contractual de conservarlos.</li>
            <li><b>Acceder gratis</b> a tus datos, incluida la descarga completa de la información de tu ganadería.</li>
            <li><b>Presentar quejas</b> ante la Superintendencia de Industria y Comercio (SIC), después de haber agotado el trámite con nosotros.</li>
        </ul>
    </section>

    <section id="procedimiento">
        <h2>9. Cómo ejercer tus derechos</h2>
        <p>Escríbenos
            @if ($legal['email'])
                a <a href="mailto:{{ $legal['email'] }}">{{ $legal['email'] }}</a>
            @endif
            desde el correo con el que te registraste, o usa el módulo de soporte dentro de la plataforma, indicando tu nombre, lo que solicitas y, si es un reclamo, los hechos y documentos que lo soportan.</p>
        <ul>
            <li><b>Consultas</b> (conocer tus datos o cómo los usamos): te respondemos en máximo 10 días hábiles. Si no es posible, te explicamos el motivo y te respondemos en máximo 5 días hábiles más.</li>
            <li><b>Reclamos</b> (corregir, actualizar, borrar o revocar): te respondemos en máximo 15 días hábiles. Si no es posible, te explicamos el motivo y te respondemos en máximo 8 días hábiles más. Si el reclamo está incompleto, te pediremos completarlo dentro de los 5 días siguientes; si pasan 2 meses sin respuesta, entenderemos que desististe.</li>
        </ul>
    </section>

    <section id="menores">
        <h2>10. Menores de edad</h2>
        <p>La plataforma está dirigida a personas mayores de edad que administran actividades ganaderas. No recogemos de forma intencional datos de menores de edad.</p>
    </section>

    <section id="cambios">
        <h2>11. Cambios y vigencia</h2>
        <p>Esta política rige desde la fecha de actualización indicada arriba. Si hacemos cambios importantes, te avisaremos dentro de la plataforma o por correo antes de que entren en vigencia. Las bases de datos estarán vigentes mientras la plataforma preste el servicio y exista una finalidad para el tratamiento.</p>
    </section>
@endsection
