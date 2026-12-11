@php
    /** Imagen de las capturas: URL en pantalla, incrustada en el PDF (Chromium no hace pedidos). */
    $img = fn (string $n) => $pdf
        ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path("manual-img/{$n}.png")))
        : asset("manual-img/{$n}.png");
    $tramos = config('portadas.grilla_tramos');
    $dias = config('portadas.dias_retencion_archivado');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manual · {{ config('app.name') }}</title>
    <style>
        :root { --azul: #1e3a8a; --acento: #2563eb; --gris: #52525b; --borde: #e4e4e7; --fondo: #f4f4f5; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #18181b; line-height: 1.55; font-size: 15px; background: #fff; }
        a { color: var(--acento); }
        .barra { position: sticky; top: 0; z-index: 5; display: flex; gap: 12px; align-items: center; padding: 10px 24px; background: #fff; border-bottom: 1px solid var(--borde); }
        .barra .titulo { font-weight: 600; flex: 1; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; background: #18181b; color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
        .btn.claro { background: #fff; color: #18181b; border: 1px solid var(--borde); }
        .layout { display: grid; grid-template-columns: 260px minmax(0, 1fr); max-width: 1180px; margin: 0 auto; }
        nav.indice { position: sticky; top: 54px; align-self: start; max-height: calc(100vh - 54px); overflow: auto; padding: 24px 16px; font-size: 13.5px; border-right: 1px solid var(--borde); }
        nav.indice ol { padding-left: 18px; margin: 0; }
        nav.indice li { margin: 4px 0; }
        nav.indice a { color: #3f3f46; text-decoration: none; }
        nav.indice a:hover { color: var(--acento); }
        main { padding: 24px 40px 80px; min-width: 0; }
        h1 { font-size: 34px; margin: 0 0 6px; color: var(--azul); line-height: 1.15; }
        h2 { font-size: 24px; color: var(--azul); margin: 48px 0 12px; padding-top: 8px; border-top: 3px solid var(--azul); }
        h3 { font-size: 18px; margin: 28px 0 8px; }
        p { margin: 8px 0; }
        ul, ol { margin: 8px 0; padding-left: 22px; }
        li { margin: 3px 0; }
        code, kbd { font-family: Consolas, "Courier New", monospace; font-size: 0.9em; }
        kbd { padding: 1px 6px; border: 1px solid #d4d4d8; border-bottom-width: 2px; border-radius: 4px; background: #fafafa; white-space: nowrap; }
        code { background: var(--fondo); padding: 1px 5px; border-radius: 4px; }
        pre { background: #18181b; color: #f4f4f5; padding: 12px 14px; border-radius: 8px; overflow-x: auto; font-size: 13px; line-height: 1.5; }
        pre code { background: none; padding: 0; }
        figure { margin: 14px 0 18px; break-inside: avoid; }
        figure img { display: block; width: 100%; border: 1px solid var(--borde); border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
        figure.chica img { width: auto; max-width: 260px; }
        figure.media img { max-width: 78%; margin: 0 auto; }
        figcaption { font-size: 13px; color: var(--gris); margin-top: 6px; }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; font-size: 14px; break-inside: avoid; }
        th, td { border: 1px solid var(--borde); padding: 6px 10px; text-align: left; vertical-align: top; }
        th { background: var(--fondo); }
        .nota, .ojo, .tecnico, .ejemplo { border-radius: 8px; padding: 10px 14px; margin: 14px 0; break-inside: avoid; }
        .nota { background: #eff6ff; border: 1px solid #bfdbfe; }
        .ojo { background: #fff7ed; border: 1px solid #fed7aa; }
        .tecnico { background: #f4f4f5; border: 1px solid #d4d4d8; }
        .ejemplo { background: #f0fdf4; border: 1px solid #bbf7d0; }
        .nota b:first-child, .ojo b:first-child, .tecnico b:first-child, .ejemplo b:first-child { display: block; margin-bottom: 2px; }
        .pasos { counter-reset: paso; list-style: none; padding-left: 0; }
        .pasos > li { counter-increment: paso; position: relative; padding-left: 36px; margin: 10px 0; }
        .pasos > li::before { content: counter(paso); position: absolute; left: 0; top: 0; width: 24px; height: 24px; border-radius: 50%; background: var(--azul); color: #fff; font-size: 13px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
        .portada-manual { padding: 30px 0 10px; }
        .portada-manual .sub { font-size: 18px; color: var(--gris); }
        .dos { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .flujo { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 13.5px; margin: 12px 0; }
        .flujo span { background: var(--fondo); border: 1px solid var(--borde); border-radius: 999px; padding: 3px 10px; }
        .flujo i { color: #a1a1aa; font-style: normal; }
        @media (max-width: 900px) { .layout { grid-template-columns: 1fr; } nav.indice { display: none; } main { padding: 16px; } .dos { grid-template-columns: 1fr; } }

        /* PDF */
        body.pdf { font-size: 11pt; }
        body.pdf main { padding: 0; }
        body.pdf .layout { display: block; max-width: none; }
        body.pdf h2 { break-before: page; margin-top: 0; }
        body.pdf h3 { break-after: avoid; }
        body.pdf figure img { max-height: 118mm; width: auto; max-width: 100%; margin: 0 auto; }
        body.pdf .portada-manual { min-height: 240mm; display: flex; flex-direction: column; justify-content: center; }
        body.pdf .portada-manual h1 { font-size: 40px; }
        body.pdf .indice-pdf ol { columns: 2; font-size: 10.5pt; }
        @media print { .barra, nav.indice { display: none; } }
    </style>
</head>
<body class="{{ $pdf ? 'pdf' : '' }}">
@unless ($pdf)
    <div class="barra">
        <span class="titulo">Manual de {{ config('app.name') }}</span>
        @auth
            <a class="btn claro" href="{{ route('dashboard') }}">Volver al sistema</a>
        @else
            <a class="btn claro" href="{{ route('login') }}">Entrar</a>
        @endauth
        <a class="btn" href="{{ route('manual.pdf') }}">⬇ Descargar PDF</a>
    </div>
@endunless

<div class="layout">
@unless ($pdf)
    <nav class="indice" aria-label="Índice">
        <ol>
            <li><a href="#como-funciona">Cómo funciona</a></li>
            <li><a href="#desde-cero">Empezar desde cero</a></li>
            <li><a href="#escuela">Cargar una escuela</a></li>
            <li><a href="#cuenta">Crear la cuenta (aceptar la invitación)</a></li>
            <li><a href="#directivo">La dirección: datos, equipo y cursos</a></li>
            <li><a href="#varias-escuelas">Maestras en varias escuelas</a></li>
            <li><a href="#alumnos">Cargar alumnos</a></li>
            <li><a href="#fotos">Fotos de los chicos</a></li>
            <li><a href="#disenos">Diseños y editor</a></li>
            <li><a href="#pdf">Generar e imprimir el PDF</a></li>
            <li><a href="#fin-de-anio">Fin de año</a></li>
            <li><a href="#cobros">Cobros y gastos</a></li>
            <li><a href="#privacidad">Privacidad</a></li>
            <li><a href="#preguntas">Preguntas frecuentes</a></li>
        </ol>
    </nav>
@endunless

<main>
    <section class="portada-manual">
        <h1>{{ config('app.name') }}</h1>
        <p class="sub">Manual de uso, con un ejemplo completo paso a paso</p>
        <p>
            El sistema arma las <b>portadas de las carpetas</b> (“Mis Trabajitos”) de cada alumno y las
            <b>hojas grupales</b> “Mis compañeritos” y “Mis compañeritas”, listas para imprimir en A4 apaisado.
            Los datos de la escuela y de la maestra se cargan una sola vez; cada alumno solo necesita su nombre,
            si es varón o mujer y, si se quiere, una foto.
        </p>
        <p>
            Cada maestra también puede llevar los <b>cobros y gastos de su curso</b>: cooperadora, carpetas, salidas,
            comprobantes de transferencia, boletas y quién debe qué.
        </p>
        <div class="ejemplo">
            <b>El ejemplo de este manual</b>
            Vamos a cargar desde cero la <b>Escuela N° 512 Juana Manso</b> (Posadas), con su directora
            <b>Graciela Benítez</b> y la maestra <b>Mariana López</b> (“Seño Mariana”), que además trabaja en la
            <b>Escuela N° 87</b> de Garupá. Mariana tiene <b>1° A turno mañana</b> con 11 alumnos.
            Todos los nombres, mails y fotos son inventados: las “fotos” son dibujos.
        </div>
        @if ($pdf)
            <div class="indice-pdf">
                <h3>Contenido</h3>
                <ol>
                    <li>Cómo funciona</li><li>Empezar desde cero</li><li>Cargar una escuela</li>
                    <li>Crear la cuenta</li><li>La dirección: datos, equipo y cursos</li><li>Maestras en varias escuelas</li>
                    <li>Cargar alumnos</li><li>Fotos de los chicos</li><li>Diseños y editor</li>
                    <li>Generar e imprimir el PDF</li><li>Fin de año</li><li>Cobros y gastos</li><li>Privacidad</li><li>Preguntas frecuentes</li>
                </ol>
            </div>
        @endif
    </section>

    {{-- ===================================================================== --}}
    <h2 id="como-funciona">1. Cómo funciona</h2>

    <h3>Quién hace qué</h3>
    <table>
        <tr><th style="width:22%">Rol</th><th>Qué puede hacer</th></tr>
        <tr><td><b>Administrador</b> (superadmin)</td><td>Da de alta las escuelas e invita a su directivo. Ve todas las escuelas y, si hace falta, carga todo él mismo: crea las cuentas de maestras y directivos, las suma a una o varias escuelas, crea los cursos y les asigna maestra (ver 3.1). Normalmente es una sola persona (quien instala el sistema).</td></tr>
        <tr><td><b>Directivo</b></td><td>Carga los datos y el logo de su escuela, invita a las maestras (y a otros directivos), crea los cursos de cada año y les asigna maestra. Ve todos los cursos de su escuela y puede imprimir sus PDF, pero no toca su contenido (alumnos, fotos, diseños, cobros): eso es de cada maestra. Pasa los cursos de año y puede reabrir un año cerrado.</td></tr>
        <tr><td><b>Maestra</b></td><td>Trabaja en <b>sus</b> cursos: carga alumnos y fotos, elige y edita los diseños, genera el PDF. Es la única que puede sacar fotos, alumnos o PDF. A fin de año cierra el año y archiva el curso. No ve los cursos de otras maestras.</td></tr>
    </table>

    <h3>El recorrido completo</h3>
    <div class="flujo">
        <span>Administrador crea la escuela</span><i>→</i>
        <span>invita al directivo</span><i>→</i>
        <span>el directivo carga logo, invita maestras y crea cursos</span><i>→</i>
        <span>la maestra carga alumnos y fotos</span><i>→</i>
        <span>elige el diseño</span><i>→</i>
        <span>genera el PDF</span><i>→</i>
        <span>a fin de año: cerrar el año, pasar de año y archivar</span>
    </div>

    <h3>Tres ideas para tener en cuenta</h3>
    <ul>
        <li><b>Todo se organiza por año lectivo.</b> Abajo a la izquierda hay un selector <b>Año lectivo</b>: los cursos de 2026 y los de 2027 son distintos, aunque tengan los mismos chicos.</li>
        <li><b>El sexo del alumno es obligatorio</b>: decide qué diseño usa su portada y en qué hoja grupal aparece (“compañeritos” o “compañeritas”).</li>
        <li><b>Nadie se registra solo.</b> Para entrar hay que recibir una invitación (de la dirección o del administrador). Así nadie de afuera ve las fotos de los chicos.</li>
    </ul>

    {{-- ===================================================================== --}}
    <h2 id="desde-cero">2. Empezar desde cero</h2>
    <p>Esto lo hace una sola vez quien instala el sistema. Si ya te dieron un usuario, salteá este capítulo.</p>

    <div class="tecnico">
        <b>En la computadora o servidor donde está instalado</b>
        <p>1. Dejar la base vacía. Quedan solo los diseños base del sistema. <b>Ojo: borra todo lo que haya.</b></p>
        <pre><code>php artisan migrate:fresh --seed</code></pre>
        <p>2. Crear la cuenta del administrador. Pide el email, el nombre y la contraseña:</p>
        <pre><code>php artisan portadas:crear-superadmin</code></pre>
        <p>3. Dejar corriendo, aparte del sitio web, el proceso que genera los PDF:</p>
        <pre><code>php artisan queue:work</code></pre>
        <p>Más detalles para el servidor (tareas programadas, límites de subida, backups) en <code>docs/operacion.md</code>.</p>
    </div>

    <p>Después, el administrador entra al sistema con ese email y contraseña. La primera vez la lista de escuelas está vacía:</p>
    <figure>
        <img src="{{ $img('01-escuelas-vacia') }}" alt="Pantalla Escuelas vacía">
        <figcaption>El administrador solo ve el menú <b>Escuelas</b>.</figcaption>
    </figure>

    {{-- ===================================================================== --}}
    <h2 id="escuela">3. Cargar una escuela</h2>
    <p><b>Quién:</b> el administrador. <b>Dónde:</b> menú <b>Escuelas</b>.</p>
    <ol class="pasos">
        <li>Completá <b>Nombre completo</b>, que es el que se imprime en las portadas, por ejemplo <i>Escuela N° 512 Juana Manso</i>. Después el <b>Nombre corto</b> (<i>Esc. 512</i>) y la <b>Localidad</b> (<i>Posadas, Misiones</i>).</li>
        <li>Tocá <b>Agregar escuela</b>. Se abre la ficha de la escuela (ver 3.1); para volver, <b>← Todas las escuelas</b>.</li>
        <li>En la fila de la escuela, en <b>Invitar</b>, escribí el email del directivo (<i>directora@escuela512.edu.ar</i>), dejá elegido <b>Directivo</b> y tocá <b>Invitar</b>.</li>
        <li>Le llega un mail para crear su cuenta. Además aparece en pantalla el <b>link de la invitación</b>: con <b>Copiar</b> se lo podés mandar por WhatsApp si el mail no llega.</li>
    </ol>
    <figure>
        <img src="{{ $img('02-escuela-creada-invitacion') }}" alt="Escuela creada e invitación al directivo">
        <figcaption>La escuela ya está creada y la invitación a la directora salió. El link vence en 7 días y sirve una sola vez.</figcaption>
    </figure>
    <div class="nota">
        <b>¿La escuela deja de usar el sistema?</b>
        Tocá <b>Activa</b> para pasarla a <b>Inactiva</b>: nadie de esa escuela puede entrar, pero no se borra nada.
    </div>

    <h3>3.1 El administrador carga todo (sin esperar a la dirección)</h3>
    <p>Si preferís dejar la escuela lista vos mismo, tocá <b>Administrar</b> en la fila de la escuela. La ficha tiene tres pestañas:</p>
    <ul>
        <li><b>Maestras y directivos</b>
            <ul>
                <li><b>Crear cuenta:</b> nombre y apellido (<i>Mariana López</i>), cómo se imprime (<i>Seño Mariana</i>), email y rol. Si no escribís contraseña se genera una. Aparece un recuadro amarillo con <b>los datos para entrar</b>: copialos y pasáselos (se muestran una sola vez). La cuenta queda lista para usar.</li>
                <li><b>Sumar por email:</b> para alguien que ya tiene cuenta (trabaja en otra escuela). Si no tiene, le llega una invitación.</li>
                <li>En la lista: cambiar el <b>rol</b>, dar de <b>baja</b>/reactivar, <b>Nueva contraseña</b> (si se la olvidó) y <b>Quitar</b> de la escuela.</li>
            </ul>
        </li>
        <li><b>Cursos:</b> elegí el año, <b>Nuevo curso</b> (grado, división, turno y maestra a cargo). En la tabla se cambia la maestra de cada curso con el desplegable.</li>
        <li><b>Datos y logo:</b> lo mismo que ve la dirección (ver 5.1).</li>
    </ul>
    <p>En el menú <b>Maestras y directivos</b> están todas las cuentas del sistema, con un buscador. Entrando a una persona se ve su <b>ficha</b>:</p>
    <ul>
        <li><b>Escuelas:</b> en cuáles trabaja y con qué rol. Con <b>Sumar a otra escuela</b> se la agrega a otra (usa la misma cuenta y elige la escuela desde el menú, ver capítulo 6).</li>
        <li><b>Cursos a cargo:</b> todos sus cursos, de todas sus escuelas. Con <b>Asignarle un curso</b> se la pone a cargo de un curso de cualquiera de las escuelas donde es maestra; con <b>Sacar</b> se la quita.</li>
        <li><b>Nueva contraseña</b> y <b>desactivar la cuenta</b> (no entra en ninguna escuela).</li>
    </ul>
    <p>En el menú <b>Grados y divisiones</b> se cargan las opciones que aparecen al crear un curso, para todas las escuelas. Vienen cargados <b>Jardín</b> y <b>1°</b> a <b>7°</b>, y las divisiones <b>A</b> a <b>D</b>.</p>
    <ul>
        <li><b>Nuevo grado</b> / <b>Nueva división</b>: nombre (<i>Sala de 5</i>, <i>Roja</i>) y orden. El orden de los grados define cómo se listan los cursos y a qué grado pasan con <b>Pasar de año</b> (Sala de 5 → Jardín → 1°…).</li>
        <li>Cambiarle el nombre a un grado o a una división lo cambia también en los cursos que ya lo usan.</li>
        <li>Un grado que usa algún curso no se puede borrar. Si borrás una división, los cursos que ya la tienen la conservan; solo deja de aparecer para cursos nuevos.</li>
    </ul>
    <div class=nota>
        <b>Ejemplo:</b> la Seño Mariana da 1° A en la Escuela 512 a la mañana y 3° B en la Escuela 220 a la tarde.
        En <b>Escuelas → Administrar</b> (Escuela 512) creás su cuenta y el curso 1° A con ella a cargo.
        Después en <b>Maestras y directivos → Mariana López</b>, <b>Sumar a otra escuela</b>: Escuela 220, Maestra;
        y en <b>Asignarle un curso</b> elegís <i>Esc. 220 · 3° B — Tarde</i>. Ella entra con una sola cuenta y ve los dos cursos (uno en cada escuela).
    </div>

    {{-- ===================================================================== --}}
    <h2 id="cuenta">4. Crear la cuenta (aceptar la invitación)</h2>
    <p><b>Quién:</b> cualquier persona invitada (directivo o maestra).</p>
    <ol class="pasos">
        <li>Abrí el link del mail (o el que te pasaron por WhatsApp).</li>
        <li>Completá tu <b>nombre y apellido</b> y el <b>nombre para las portadas</b>, que es el que se imprime: <i>Seño Mariana</i>, <i>Seño Lau</i>, <i>Prof. Gómez</i>.</li>
        <li>Elegí una contraseña, repetila y tocá <b>Crear cuenta</b>. Ya quedás adentro.</li>
    </ol>
    <figure class="media">
        <img src="{{ $img('03-aceptar-invitacion') }}" alt="Formulario para crear la cuenta">
        <figcaption>La directora del ejemplo creando su cuenta.</figcaption>
    </figure>
    <div class="ojo">
        <b>“Invitación no válida”</b>
        El link venció (pasaron más de 7 días) o ya se usó. Pedí que te inviten de nuevo: la dirección tiene un botón <b>Reenviar</b>.
    </div>
    <p>Para cambiar después el nombre, el email o la contraseña: menú de tu nombre (abajo a la izquierda) → <b>Mi cuenta</b>.</p>

    {{-- ===================================================================== --}}
    <h2 id="directivo">5. La dirección: datos, equipo y cursos</h2>

    <h3>5.1 Datos y logo de la escuela</h3>
    <p>Menú <b>Escuela → Datos y logo</b>. Lo que pongas acá se imprime en todas las portadas: las maestras no lo tienen que tipear.</p>
    <ul>
        <li>Revisá el nombre completo, el nombre corto y la localidad, y tocá <b>Guardar</b>.</li>
        <li>Subí el <b>logo</b> en PNG (mejor con fondo transparente) o SVG, de hasta 3 MB. Aparece en las portadas donde el diseño tenga un recuadro de logo.</li>
    </ul>
    <figure>
        <img src="{{ $img('04-datos-escuela') }}" alt="Datos y logo de la escuela">
    </figure>

    <h3>5.2 Invitar a las maestras (y a otros directivos)</h3>
    <p>Menú <b>Escuela → Maestras y directivos</b>.</p>
    <ol class="pasos">
        <li>Escribí el email de la maestra (<i>mariana.lopez@gmail.com</i>), elegí <b>Como: Maestra</b> y tocá <b>Invitar</b>.</li>
        <li>Igual que antes, le llega un mail y tenés el link para copiar y mandárselo por WhatsApp.</li>
        <li>Mientras no la acepte, aparece en <b>Invitaciones sin aceptar</b>, con un botón <b>Reenviar</b> por si venció.</li>
    </ol>
    <figure>
        <img src="{{ $img('05-invitar-maestra') }}" alt="Invitar maestra">
    </figure>
    <p>Para sumar a una vicedirectora o secretaria que también arme cursos, invitala con <b>Como: Directivo</b>.</p>
    <p>Para <b>dar de baja</b> a alguien, tocá su estado <b>Activa</b>: pasa a <b>De baja</b> y no puede entrar a los cursos de esta escuela. Si trabaja en otras escuelas, ahí sigue igual. Se puede reactivar cuando quieras.</p>

    <h3>5.3 Crear los cursos del año y asignar la maestra</h3>
    <p>Menú <b>Escuela → Alta de cursos</b>. Los cursos se crean <b>para el año elegido</b> abajo a la izquierda.</p>
    <ol class="pasos">
        <li>Tocá <b>Nuevo curso</b>.</li>
        <li>Elegí grado, división y turno, por ejemplo <b>1°</b>, <b>A</b>, <b>Mañana</b>. Los grados y las divisiones salen de las listas que carga el administrador (ver 3.1); si falta alguno, pedíselo.</li>
        <li>En <b>Maestra a cargo</b> elegí a la maestra. Aparecen solo las que ya aceptaron la invitación.</li>
        <li><b>Guardar</b>. Desde ese momento la maestra ve el curso en <b>Mis cursos</b>.</li>
    </ol>
    <div class="dos">
        <figure><img src="{{ $img('06-nuevo-curso') }}" alt="Nuevo curso"><figcaption>Alta de 1° A turno mañana para la Seño Mariana.</figcaption></figure>
        <figure><img src="{{ $img('07-cursos-lista') }}" alt="Lista de cursos"><figcaption>Desde la lista también se <b>pasa de año</b>, se edita y se borra (solo los cursos sin alumnos).</figcaption></figure>
    </div>
    <div class="nota">
        <b>No puede haber dos cursos iguales</b>
        En una escuela y un año no se repite la combinación grado + división + turno.
        Se puede cambiar la maestra a cargo en cualquier momento con el lápiz ✎.
    </div>

    {{-- ===================================================================== --}}
    <h2 id="varias-escuelas">6. Maestras en varias escuelas</h2>
    <p>
        Una maestra usa <b>una sola cuenta</b> (un email, una contraseña) aunque trabaje en varias escuelas.
        Cada escuela la suma por su lado. Si su email ya tiene cuenta, la invitación no le pide crear otra:
        la suma directamente y le avisa por mail.
    </p>
    <div class="ejemplo">
        <b>En el ejemplo</b>
        El administrador carga la Escuela N° 87 de Garupá e invita a <i>mariana.lopez@gmail.com</i> como <b>Maestra</b>.
        Como Mariana ya tenía cuenta (por la 512), queda sumada al instante. Lo mismo pasa si la invita el directivo de la 87 desde su pantalla <b>Maestras y directivos</b>.
    </div>
    <figure>
        <img src="{{ $img('08-maestra-en-dos-escuelas') }}" alt="Maestra sumada a una segunda escuela">
        <figcaption>Debajo de cada escuela se ve quién trabaja ahí y con qué rol. Mariana figura en las dos.</figcaption>
    </figure>
    <p>Cuando la maestra entra, ve abajo a la izquierda el selector <b>Escuela</b> y elige en cuál trabajar:</p>
    <figure class="chica">
        <img src="{{ $img('09b-selector-escuela') }}" alt="Selector de escuela">
        <figcaption>Al cambiar de escuela cambian los cursos, los alumnos y los diseños que ve.</figcaption>
    </figure>
    <ul>
        <li>Puede tener <b>roles distintos</b> en cada escuela: por ejemplo, directora en una y maestra en otra.</li>
        <li>El <b>nombre para las portadas</b> (“Seño Mariana”) es el mismo en todas.</li>
        <li>Si una escuela la da de baja, sigue entrando a las demás.</li>
    </ul>

    {{-- ===================================================================== --}}
    <h2 id="alumnos">7. Cargar alumnos</h2>
    <p><b>Quién:</b> la maestra del curso (o la dirección). <b>Dónde:</b> <b>Mis cursos</b> → el curso → pestaña <b>Alumnos</b>.</p>
    <figure>
        <img src="{{ $img('09-mis-cursos') }}" alt="Mis cursos">
        <figcaption>La Seño Mariana ve solo sus cursos del año elegido.</figcaption>
    </figure>
    <p>Hay tres maneras de cargar alumnos. Se pueden combinar.</p>

    <h3>7.1 Uno por uno</h3>
    <p>Tocá <b>Agregar alumno</b> y completá apellido(s), nombre(s) y <b>sexo</b>. El campo <b>Nombre en la hoja grupal</b> es opcional: si lo dejás vacío se usa el primer nombre (<i>Mateo Joaquín</i> → <i>Mateo</i>).</p>
    <figure class="media">
        <img src="{{ $img('11-alumno-nuevo') }}" alt="Agregar alumno">
    </figure>

    <h3>7.2 Desde una planilla (Excel o CSV)</h3>
    <p>Tocá <b>Importar alumnos o fotos</b>. La planilla tiene que tener estas columnas (la primera fila con los títulos es opcional):</p>
    <table>
        <tr><th>apellido</th><th>nombre</th><th>sexo</th><th>nombre en grilla <span style="font-weight:normal">(opcional)</span></th></tr>
        <tr><td>Duarte</td><td>Thiago</td><td>V</td><td></td></tr>
        <tr><td>Fernández</td><td>Mateo Joaquín</td><td>V</td><td>Mateo</td></tr>
        <tr><td>González</td><td>Martina Sofía</td><td>M</td><td></td></tr>
    </table>
    <ul>
        <li><b>Sexo:</b> <b>V</b> para varón, <b>M</b> para mujer. También se acepta escrito: <i>varón</i>, <i>mujer</i>, <i>F</i>, <i>nena</i>, <i>nene</i>.</li>
        <li>Sirven archivos <b>.xlsx</b> (Excel), <b>.ods</b> (LibreOffice) y <b>.csv</b>, separados con punto y coma o con coma. El enlace <b>Bajar planilla de ejemplo</b> te da una lista para completar.</li>
        <li>Primero aparece una <b>vista previa</b>; <b>no se guarda nada hasta que tocás Confirmar e inscribir</b>.</li>
    </ul>
    <figure>
        <img src="{{ $img('12-importar-vista-previa') }}" alt="Vista previa de la importación">
        <figcaption>En el ejemplo, la fila 12 no tiene sexo: se marca en rojo y no se importa. Las otras 10 se inscriben.</figcaption>
    </figure>
    <p>En la vista previa puede aparecer:</p>
    <table>
        <tr><th>Estado</th><th>Qué significa</th></tr>
        <tr><td>Nuevo</td><td>Se crea el alumno y se lo inscribe en el curso.</td></tr>
        <tr><td>Ya estaba cargado en la escuela</td><td>Existe un alumno con el mismo apellido y nombre (por ejemplo, del año anterior): se reutiliza, con su foto, en vez de duplicarlo.</td></tr>
        <tr><td>Ya está en este curso</td><td>Se saltea.</td></tr>
        <tr><td>Error (en rojo)</td><td>Falta un dato, el sexo no es válido, está repetido en la planilla o ya está inscripto en otro curso este año. Corregilo en la planilla y volvé a subirla, o cargalo a mano.</td></tr>
    </table>

    <h3>7.3 Alumnos que ya estaban en la escuela</h3>
    <p>En la pantalla del curso, el buscador <b>Agregar alumno ya cargado en la escuela</b> encuentra chicos de otros años o cursos (escribí dos letras del apellido o del nombre) y los inscribe con un clic.</p>

    <h3>7.4 La lista del curso</h3>
    <figure>
        <img src="{{ $img('13-alumnos-cargados') }}" alt="Lista de alumnos">
        <figcaption>Varones y mujeres por separado: es el orden en que salen en el PDF y en las hojas grupales.</figcaption>
    </figure>
    <ul>
        <li><b>Cambiar el orden:</b> arrastrá la manija <b>☰</b> de cada alumno. Si después querés volver al orden alfabético, usá el botón <b>Orden alfabético</b>.</li>
        <li><b>Editar</b> (✎): corregir nombre, sexo o nombre en la grilla.</li>
        <li><b>Quitar</b> (✕): lo saca de este curso. Sus datos y su foto quedan en la escuela.</li>
        <li><b>Diseño del curso</b> (desplegable): para que un alumno use otro diseño de portada que el resto, por ejemplo uno de su equipo de fútbol hecho en el editor.</li>
    </ul>
    <div class="ojo">
        <b>Máximo por hoja grupal: {{ \App\Services\GrillaLayout::maximo() }} alumnos de cada sexo</b>
        Si un curso tiene más de {{ \App\Services\GrillaLayout::maximo() }} varones (o mujeres), aparece un aviso rojo y no se puede generar la hoja grupal de ese grupo.
    </div>

    {{-- ===================================================================== --}}
    <h2 id="fotos">8. Fotos de los chicos</h2>
    <p>La foto es opcional. Si un alumno no tiene foto, su lugar queda con un marco vacío.</p>

    <h3>8.1 Una por una (con el celular o la compu)</h3>
    <ol class="pasos">
        <li>En la lista del curso, tocá el cuadradito de la foto (o la cámara 📷) del alumno.</li>
        <li><b>Sacar foto</b> abre la cámara del celular; <b>Elegir archivo</b> busca una foto guardada.</li>
        <li>Acomodá la foto: se recorta en formato vertical (4:5). Arrastrá la foto para encuadrar la cara y usá la rueda del mouse o dos dedos para acercar. También están los botones: <b>🔍+ acercar</b> (la cara se ve más grande), <b>🔍− alejar</b>, <b>flechas ← → ↑ ↓</b> para moverla de a poco, <b>↺ ↻</b> para girarla, <b>−2° / +2°</b> para enderezarla, <b>espejar</b> y <b>Restablecer</b>. El cuadrito <b>“Así queda”</b> muestra el resultado.</li>
        <li>Marcá <b>“La madre, el padre o tutor autorizó…”</b>: <b>sin esa casilla no se guarda</b>.</li>
        <li><b>Guardar foto</b>.</li>
    </ol>
    <figure>
        <img src="{{ $img('14-foto-recorte') }}" alt="Recorte de la foto">
    </figure>
    <h3>Volver a acomodar una foto ya subida</h3>
    <p>Abrí la foto del alumno y tocá <b>Ajustar encuadre</b>: vuelve a aparecer la foto entera con el encuadre que tenía, y se puede acercar, alejar, mover o girar de nuevo. No hace falta volver a marcar la autorización (es la misma foto). Sirve también para las fotos que vinieron en el ZIP, que se recortan solas al centro.</p>

    <h3>8.2 Todas juntas (ZIP)</h3>
    <p>Si tenés las fotos en la compu, poné una por alumno en una carpeta, comprimila en <b>.zip</b> y subila en <b>Importar alumnos o fotos → Fotos en lote (ZIP)</b>.</p>
    <ul>
        <li>Nombrá cada archivo con el <b>apellido y nombre</b> del alumno: <code>duarte_thiago.jpg</code>, <code>Fernández Mateo Joaquín.png</code>, <code>gonzalez_martina_sofia.jpg</code>. No importan las tildes, las mayúsculas ni el orden.</li>
        <li>Se recortan solas al centro en formato 4:5. Si alguna quedó mal encuadrada, después se arregla con <b>Ajustar encuadre</b> (ver 8.1).</li>
        <li>Marcá la casilla de autorización (una sola vez para todo el lote) y tocá <b>Subir fotos</b>.</li>
        <li>Las que no se pudieron emparejar (por ejemplo <code>IMG_20260311_0932.png</code>) aparecen con su miniatura: elegí a quién corresponde y tocá <b>Asignar</b>.</li>
    </ul>
    <figure>
        <img src="{{ $img('15-zip-resultado') }}" alt="Resultado del ZIP">
        <figcaption>10 fotos se asignaron solas; la que se llamaba como la sacó el celular se asigna a mano.</figcaption>
    </figure>
    <figure>
        <img src="{{ $img('16-alumnos-con-fotos') }}" alt="Alumnos con fotos">
        <figcaption>El curso del ejemplo con todas sus fotos.</figcaption>
    </figure>

    {{-- ===================================================================== --}}
    <h2 id="disenos">9. Diseños y editor</h2>
    <p>Pestaña <b>Diseños</b> del curso. Cada curso tiene <b>cuatro diseños</b>: portada y hoja grupal para varones, y portada y hoja grupal para mujeres. Al principio usa los diseños base del sistema (espacio para varones, flores y mariposas para mujeres).</p>
    <p>Además, para varones y para mujeres se puede sumar una <b>hoja extra</b>: tocá <b>Crear</b> en su recuadro y diseñala en el editor (textos, imágenes y datos del curso, de la escuela y de la maestra). Se imprime <b>una sola vez</b> para varones y una para mujeres, como la grupal, al final de <b>Todo el curso</b> y de <b>Hojas grupales</b>. Con el tacho se quita.</p>
    <figure>
        <img src="{{ $img('17-disenos') }}" alt="Pestaña Diseños">
    </figure>
    <ul>
        <li><b>Editar</b> abre el editor visual. La primera vez se hace una <b>copia propia</b> del diseño base: lo que cambies no afecta a nadie más.</li>
        <li><b>Empezar de otro diseño</b>: copiar un tema del sistema o de la escuela, el diseño de <b>otro curso tuyo (también de otro año)</b> o de uno que otra maestra haya habilitado, o arrancar <b>en blanco</b>.</li>
        <li><b>Copiar todos los diseños de otro curso</b>: trae de una vez los de varones y mujeres (portada, grupal y hoja extra) y reemplaza los del curso. Es una copia: podés cambiarla sin tocar la original.
            <br><b>Ejemplo:</b> la seño de Jardín B 4 ya hizo los diseños. En su curso activa <b>Permitir que otras maestras de la escuela copien estos diseños</b>. La seño de Jardín B 5 entra a los Diseños de su curso, elige Jardín B 4 y toca <b>Copiar todo</b>. No ve a los alumnos ni las fotos de B 4. Se copia lo que esté guardado con <b>Guardar diseño</b>, no los borradores.</li>
        <li><b>Compartir con la escuela</b> (solo directivos): publica el diseño para que todas las maestras lo puedan usar como punto de partida.</li>
    </ul>

    <h3>9.1 El editor</h3>
    <figure>
        <img src="{{ $img('18-editor') }}" alt="Editor de portadas">
        <figcaption>A la izquierda se agregan elementos y se ven las capas; al centro está la hoja; a la derecha, las propiedades del elemento elegido.</figcaption>
    </figure>
    <ul>
        <li><b>Mover:</b> arrastrá el elemento. <b>Agrandar o achicar:</b> las manijas de las esquinas. <b>Girar:</b> la manija redonda de arriba. Con <b>Imán</b> prendido se alinea solo con los bordes, el centro y los otros elementos.</li>
        <li><b>Agregar:</b> texto, logo, imagen (de la biblioteca), recuadro, foto del alumno y <b>campos automáticos</b> (ver la tabla).</li>
        <li><b>Escribir:</b> doble clic sobre un texto.</li>
        <li><b>Estilo:</b> letra, tamaño, color, contorno, negrita, alineación. <b>Ajustar al ancho</b> achica la letra para que un apellido largo entre en una sola línea.</li>
        <li><b>Fondo de la hoja:</b> un color o una imagen.</li>
        <li><b>Difuminar borde:</b> en una imagen (o en la imagen de fondo) elegí <b>Difuminar borde</b>: lado izquierdo, derecho, arriba, abajo, los dos costados o todo el borde, y con <b>Cuánto se difumina</b> el ancho de la transición. Así una ilustración grande se funde suavemente con el resto de la hoja. Funciona mejor con el ajuste <b>Llenar el recuadro</b>.</li>
        <li><b>Vista previa con un alumno real:</b> elegí un alumno arriba para ver cómo queda con sus datos. <b>Vista previa exacta</b> muestra la hoja tal cual sale en el PDF.</li>
        <li>Se <b>guarda solo</b> cada pocos segundos como borrador. Para que el diseño se use en el PDF, tocá <b>Guardar diseño</b>.</li>
    </ul>

    <h3>9.2 Campos automáticos</h3>
    <p>Se completan solos con los datos de cada alumno, de la escuela y tuyos. También se pueden escribir dentro de un texto entre llaves, por ejemplo <code>Ciclo lectivo {anio}</code>.</p>
    <table>
        <tr><th>Campo</th><th>Qué pone</th><th>Ejemplo</th></tr>
        @php($ejemplos = ['{apellido}' => 'Fernández', '{nombre}' => 'Mateo Joaquín', '{apellido_nombre}' => 'Fernández, Mateo Joaquín', '{nombre_grilla}' => 'Mateo', '{seño}' => 'Seño Mariana', '{escuela}' => 'Escuela N° 512 Juana Manso', '{escuela_corto}' => 'Esc. 512', '{localidad}' => 'Posadas, Misiones', '{curso}' => '1° A', '{turno}' => 'Mañana', '{anio}' => '2026'])
        @foreach (config('portadas.campos') as $campo => $desc)
            <tr><td><code>{{ $campo }}</code></td><td>{{ $desc }}</td><td>{{ $ejemplos[$campo] ?? '' }}</td></tr>
        @endforeach
    </table>

    <h3>9.3 La hoja grupal</h3>
    <p>La hoja grupal tiene una <b>grilla</b> que acomoda sola las fotos según la cantidad de chicos:</p>
    <table>
        <tr><th>Alumnos del mismo sexo</th><th>Grilla (filas × columnas)</th></tr>
        @php($desde = 1)
        @foreach ($tramos as $t)
            <tr><td>{{ $desde }} a {{ $t['hasta'] }}</td><td>{{ $t['filas'] }} × {{ $t['columnas'] }}</td></tr>
            @php($desde = $t['hasta'] + 1)
        @endforeach
    </table>
    <figure>
        <img src="{{ $img('19-editor-grupal') }}" alt="Editor de la hoja grupal">
        <figcaption>En el editor de la hoja grupal se ve la grilla con los chicos reales del curso. Se puede cambiar la forma de las fotos (óvalo, círculo, rectángulo), el marco y la letra de los nombres.</figcaption>
    </figure>

    <h3>9.4 Atajos del teclado</h3>
    <table>
        <tr><th>Tecla</th><th>Qué hace</th></tr>
        <tr><td><kbd>←</kbd> <kbd>→</kbd> <kbd>↑</kbd> <kbd>↓</kbd></td><td>Mueve 1 mm (con <kbd>Shift</kbd>, 5 mm)</td></tr>
        <tr><td><kbd>Ctrl</kbd> + <kbd>Z</kbd></td><td>Deshacer</td></tr>
        <tr><td><kbd>Ctrl</kbd> + <kbd>Y</kbd></td><td>Rehacer</td></tr>
        <tr><td><kbd>Ctrl</kbd> + <kbd>D</kbd></td><td>Duplicar</td></tr>
        <tr><td><kbd>Supr</kbd></td><td>Borrar el elemento</td></tr>
        <tr><td><kbd>Ctrl</kbd> + <kbd>S</kbd></td><td>Guardar diseño</td></tr>
        <tr><td><kbd>Esc</kbd></td><td>Soltar la selección</td></tr>
    </table>

    <h3>9.5 Biblioteca de imágenes</h3>
    <p>Menú <b>Biblioteca de imágenes</b>: fondos y dibujos propios para usar en el editor. Al subir una imagen hay que confirmar que <b>tenés derecho a usarla</b>: no uses personajes con licencia (Disney, Marvel, etc.) ni imágenes bajadas de internet sin permiso. Las imágenes que sube un directivo pueden quedar compartidas para toda la escuela.</p>
    <figure>
        <img src="{{ $img('25-biblioteca') }}" alt="Biblioteca de imágenes">
    </figure>

    {{-- ===================================================================== --}}
    <h2 id="pdf">10. Generar e imprimir el PDF</h2>
    <p>Pestaña <b>Generar PDF</b> del curso.</p>
    <figure>
        <img src="{{ $img('20-generar') }}" alt="Generar PDF">
        <figcaption>A la izquierda, la <b>vista previa</b>: elegí cualquier alumno o una hoja grupal para ver exactamente cómo se imprime.</figcaption>
    </figure>
    <table>
        <tr><th>Botón</th><th>Qué genera</th></tr>
        <tr><td><b>Todo el curso</b></td><td>Un solo PDF: portadas de varones, portadas de mujeres, hoja grupal de varones y hoja grupal de mujeres.</td></tr>
        <tr><td>Todas las portadas del curso</td><td>Solo las portadas individuales.</td></tr>
        <tr><td>Hojas grupales</td><td>Solo “Mis compañeritos” y “Mis compañeritas”.</td></tr>
        <tr><td>Portada de este alumno</td><td>La del alumno elegido en la vista previa (por ejemplo, si se incorporó uno nuevo).</td></tr>
        <tr><td>ZIP con un PDF por alumno</td><td>Un archivo por chico, por si los imprimen las familias.</td></tr>
    </table>
    <p>El PDF tarda unos segundos (unos 2 segundos para 25 hojas). Cuando está listo aparece en <b>Últimas generaciones</b> con el botón <b>Descargar</b>. No hace falta quedarse mirando: podés seguir trabajando y volver después.</p>
    <figure>
        <img src="{{ $img('21-generado') }}" alt="PDF generado">
        <figcaption>El PDF del ejemplo: 13 hojas (11 portadas y 2 hojas grupales).</figcaption>
    </figure>
    <p>Así salen las hojas del ejemplo:</p>
    <div class="dos">
        <figure><img src="{{ $img('22-hoja-portada') }}" alt="Portada"><figcaption>Portada individual (diseño de varones).</figcaption></figure>
        <figure><img src="{{ $img('23-hoja-grupal') }}" alt="Hoja grupal"><figcaption>Hoja grupal de mujeres (5 chicas: grilla de 2 × 4).</figcaption></figure>
    </div>

    <h3>Para imprimir bien</h3>
    <ul>
        <li>Papel <b>A4</b>, orientación <b>horizontal (apaisada)</b>.</li>
        <li>En el diálogo de impresión elegí <b>Tamaño real / 100 %</b>, no “Ajustar a la página”.</li>
        <li>Si la impresora deja un margen blanco en el borde es normal: casi ninguna imprime “sin bordes”. Los diseños base dejan aire para eso.</li>
    </ul>

    {{-- ===================================================================== --}}
    <h2 id="fin-de-anio">11. Fin de año</h2>

    <h3>11.1 Historial</h3>
    <p>Pestaña <b>Historial</b> del curso: todos los PDF generados (quién, cuándo, cuántas hojas) para volver a descargarlos. La dirección ve también los años anteriores del mismo grupo.</p>
    <figure>
        <img src="{{ $img('24-historial') }}" alt="Historial">
    </figure>

    <h3>11.2 Pasar de año</h3>
    <p><b>Quién:</b> la dirección. <b>Dónde:</b> <b>Alta de cursos</b> → <b>Pasar de año</b> en la fila del curso.</p>
    <ol class="pasos">
        <li>Ya vienen propuestos el año siguiente y el grado siguiente (1° A 2026 → 2° A 2027). Se pueden cambiar la división, el turno y la maestra.</li>
        <li>Destildá a los chicos que <b>no pasan</b>. Si alguno <b>repite</b>, marcá <b>repite</b> al lado de su nombre: queda inscripto en el mismo grado del año siguiente (si ese curso no existe, se crea y podés elegir su maestra). Los destildados sin <b>repite</b> se toman como que se fueron de la escuela.</li>
        <li>Dejá marcado <b>Copiar los diseños</b> para que el curso nuevo arranque con los mismos. La copia queda a nombre de la maestra nueva y se puede editar sin tocar la del año anterior.</li>
        <li>Si el curso tiene cobros que <b>se cobran todos los años</b> (por ejemplo, la cooperadora), aparece <b>Copiar los cobros que se repiten todos los años</b>. Dejalo marcado y pasan al curso nuevo con las fechas del año siguiente (ver <a href="#cobros">12.2</a>).</li>
        <li><b>Crear curso 2027</b>. Los alumnos pasan con su orden, sus fotos y sus diseños puntuales.</li>
    </ol>
    <figure>
        <img src="{{ $img('27-pasar-de-anio') }}" alt="Pasar de año">
    </figure>
    <p>El curso del año anterior <b>no cambia</b>: sigue en el historial con sus PDF.</p>

    <h3>11.3 Cerrar el año</h3>
    <p><b>Quién:</b> la maestra a cargo (también puede la dirección). <b>Dónde:</b> botón <b>Cerrar año</b> arriba, al lado del nombre del curso.</p>
    <p>Con el año cerrado el curso queda de <b>solo lectura</b>: no se agregan, sacan ni cambian alumnos, fotos, diseños, cobros, pagos ni gastos. Se puede seguir viendo todo y <b>volver a imprimir</b>. No se borra nada. Si hay que corregir algo, la dirección lo puede <b>reabrir</b>.</p>

    <h3>11.4 Archivar</h3>
    <p><b>Quién:</b> solo la maestra a cargo, con el año ya cerrado. <b>Dónde:</b> botón <b>Archivar</b> al lado de <b>Año cerrado</b>. Archivado, el curso se ve y se descargan sus PDF, pero no se generan nuevos. Se puede <b>Desarchivar</b>.</p>
    <div class="ojo">
        <b>A los {{ $dias }} días de archivado se borran fotos y PDF</b>
        Por la privacidad de los chicos, {{ $dias }} días después de archivar un curso el sistema borra solo sus PDF y las fotos de los alumnos que <b>ya no siguen en la escuela</b>. Las fotos de los que pasaron a otro curso activo se conservan. Si necesitás guardar los PDF, descargalos antes.
    </div>

    {{-- ===================================================================== --}}
    <h2 id="cobros">12. Cobros y gastos</h2>
    <p>Además de las portadas, cada maestra puede llevar la <b>plata de su curso</b>: lo que junta durante el año (cooperadora, carpetas, salidas…), lo que gasta con sus boletas y quién le debe.</p>
    <ul>
        <li><b>Dónde:</b> pestaña <b>Cobros</b> del curso, o <b>Cobros y gastos</b> en el menú de la izquierda.</li>
        <li><b>Quién:</b> la maestra a cargo carga y modifica. La dirección ve los cobros de todos los cursos, pero no los modifica. Con el año cerrado o el curso archivado quedan de solo lectura.</li>
        <li>Las familias no entran al sistema: te mandan el comprobante (por WhatsApp, por ejemplo) y lo subís vos al registrar el pago.</li>
    </ul>
    <div class="ejemplo">
        <b>El ejemplo</b>
        Seño Mariana cobra en 1° A la <b>Cooperadora</b> ($ 3.000 por mes, de marzo a diciembre, vence el 10 de cada mes) y la <b>Carpeta</b> ($ 8.000, hasta el 30 de abril). Ahora suma la <b>Salida a la granja</b>. Olivia Ortiz tiene beca de la cooperadora y Felipe Sosa paga la mitad porque tiene hermanos en la escuela.
    </div>
    <figure>
        <img src="{{ $img('28-cobros-cursos') }}" alt="Cobros y gastos: resumen de los cursos">
        <figcaption>En <b>Cobros y gastos</b> se ve cada curso con lo que hay en caja y la deuda vencida. La dirección ve todos los cursos de la escuela.</figcaption>
    </figure>

    <h3>12.1 Crear lo que se cobra (conceptos)</h3>
    <p>Hay que crear un <b>concepto</b> por cada cosa que se cobra. Se pueden crear todos los que hagan falta, con el nombre que quieras.</p>
    <ol class="pasos">
        <li>Pestaña <b>Cobros</b> del curso → <b>Nuevo concepto</b>.</li>
        <li>Escribí el <b>nombre</b> y elegí <b>cómo se cobra</b>:
            <ul>
                <li><b>Pago único</b> (carpeta, salida, acto): un solo monto, con una <b>fecha límite</b> opcional.</li>
                <li><b>Cuota mensual</b> (cooperadora): el monto por mes, de qué mes a qué mes y qué <b>día vence</b>. Se arma una cuota por mes.</li>
            </ul>
        </li>
        <li>Escribí el <b>monto</b>. Sirve <i>6500</i>, <i>6.500</i> o <i>6.500,50</i>.</li>
        <li>Las fechas se escriben como <b>día/mes/año</b>: con tipear los números alcanza (<i>20122026</i> queda <i>20/12/2026</i>).</li>
        <li>Marcá <b>Se cobra todos los años</b> si es algo que se repite cada año, como la cooperadora. Dejalo sin marcar si es solo de este año (una salida, un acto).</li>
        <li>Elegí un <b>color</b> para reconocerlo y tocá <b>Guardar</b>.</li>
    </ol>
    <figure>
        <img src="{{ $img('29-cobros-nuevo-concepto') }}" alt="Nuevo concepto">
    </figure>
    <p>Cada concepto queda como una tarjeta con lo <b>cobrado</b>, lo que <b>falta cobrar</b>, lo <b>vencido</b>, lo <b>gastado</b> y la <b>caja</b>, que es lo que queda de esa plata. Arriba está el resumen de todo el curso.</p>
    <figure>
        <img src="{{ $img('30-cobros-conceptos') }}" alt="Conceptos del curso">
    </figure>
    <p>Desde el menú <b>⋮</b> de cada tarjeta:</p>
    <ul>
        <li><b>Editar:</b> si cambiás el monto mensual, se actualizan los meses que tenían el monto anterior. Los meses que cambiaste a mano quedan como están.</li>
        <li><b>Duplicar:</b> lo copia con sus cuotas, en este curso o en tu curso del año siguiente. Si es de otro año, las fechas se corren solas.</li>
        <li><b>Archivar:</b> lo deja de mostrar como pendiente pero conserva todo. Se puede desarchivar.</li>
        <li><b>Borrar:</b> solo si todavía no tiene pagos.</li>
    </ul>

    <h3>12.2 Conceptos de todos los años y conceptos de un solo año</h3>
    <p>Hay cosas que se cobran <b>todos los años</b> (la cooperadora, el seguro escolar) y otras que son <b>de un solo año</b> (la salida a la granja, el acto de fin de curso). Los de todos los años llevan la marca <b>🔁 Todos los años</b> en su tarjeta. Se puede cambiar en cualquier momento desde <b>Editar</b>.</p>
    <ul>
        <li><b>Al pasar de año</b> el curso (lo hace la dirección), los conceptos de todos los años se copian solos al curso nuevo: con sus cuotas, el mismo monto y las fechas del año siguiente. Los de un solo año no pasan.</li>
        <li>Si el curso del año nuevo se creó de cero, al entrar a su pestaña <b>Cobros</b> aparece un aviso: <i>“En 1° A 2026 se cobraba todos los años: Cooperadora”</i>. Con <b>Traer</b> se copian a este curso.</li>
        <li>Lo que <b>no</b> pasa: los pagos, la deuda del año anterior y las excepciones (exentos y montos distintos). Si un alumno sigue con beca, volvé a marcarlo.</li>
        <li>Si el monto cambia (lo más común es que la cooperadora aumente), entrá a <b>Editar</b> y poné el monto nuevo.</li>
        <li>Los conceptos archivados no pasan, aunque sean de todos los años.</li>
    </ul>

    <h3>12.3 La grilla de un concepto</h3>
    <p>Tocá <b>Ver</b> (o el nombre del concepto) para ver a todos los alumnos con cada cuota. Los colores indican el estado:</p>
    <ul>
        <li><b>Verde ✓:</b> pagado.</li>
        <li><b>Amarillo:</b> pagó una parte (muestra cuánto pagó).</li>
        <li><b>Gris:</b> pendiente, todavía no venció.</li>
        <li><b>Rojo:</b> vencido sin pagar (muestra cuánto debe).</li>
        <li><b>Celeste —:</b> exento.</li>
    </ul>
    <p>La última columna, <b>Debe</b>, suma lo que le falta pagar de ese concepto a cada alumno.</p>
    <figure>
        <img src="{{ $img('31-cobros-grilla') }}" alt="Grilla de la Cooperadora">
        <figcaption>Para cambiar el monto o el vencimiento de un mes, tocá su nombre en la cabecera. Con <b>+</b> se agrega otra cuota (por ejemplo, una cuota extra).</figcaption>
    </figure>

    <h3>12.4 Registrar un pago y subir el comprobante</h3>
    <ol class="pasos">
        <li>En la grilla, tocá la <b>celda roja o gris</b> del alumno. Se abre <b>Registrar pago</b> con el alumno, el concepto y lo que debe de esa cuota. También está el botón <b>Registrar pago</b> arriba.</li>
        <li>Escribí el <b>monto recibido</b>. Se reparte solo entre las cuotas que debe, <b>empezando por la más vieja</b>. En el ejemplo, Emma Cabrera manda $ 9.000 y se pagan julio, agosto y septiembre.</li>
        <li>En <b>Qué paga</b> podés corregir el reparto: pagar solo una parte de una cuota, o elegir otros meses. Con el concepto en <b>Varios</b>, se reparte a mano entre distintos conceptos (por ejemplo, cooperadora y carpeta en una misma transferencia).</li>
        <li>Revisá la <b>fecha</b> y el <b>medio</b> (efectivo, transferencia u otro).</li>
        <li>Si fue una transferencia, en <b>Comprobante</b> subí la captura o el PDF que te mandó la familia (foto JPG, PNG o PDF, hasta 10 MB).</li>
        <li><b>Guardar pago</b>.</li>
    </ol>
    <figure>
        <img src="{{ $img('32-cobros-registrar-pago') }}" alt="Registrar pago">
    </figure>
    <p>Nunca se puede cobrar más de lo que se debe de una cuota. Si te equivocaste, <b>anulá</b> el pago (🗑) en la pestaña <b>Pagos</b> o en la ficha del alumno: las cuotas vuelven a quedar pendientes. Después lo cargás de nuevo.</p>

    <h3>12.5 Exentos y montos distintos</h3>
    <p>En la grilla, el ícono <b>⚙</b> junto al nombre del alumno abre sus excepciones para ese concepto:</p>
    <ul>
        <li><b>Paga lo mismo que todos</b> (lo normal).</li>
        <li><b>No paga (exento):</b> por ejemplo, una beca. Sus cuotas se ven en celeste y no cuentan como deuda.</li>
        <li><b>Paga otro monto:</b> por ejemplo, descuento por hermanos. En un concepto mensual es el monto de cada mes.</li>
    </ul>
    <p>Se puede anotar el <b>motivo</b> (beca, hermanos, entró en agosto…). Queda a la vista al pasar el mouse sobre la marca que aparece al lado del nombre.</p>
    <figure>
        <img src="{{ $img('33-cobros-excepcion') }}" alt="Excepción de un alumno en todas las cuotas">
        <figcaption>Felipe Sosa paga $ 1.500 por mes en lugar de $ 3.000, porque tiene hermanos en la escuela.</figcaption>
    </figure>
    <p>En un concepto con varias cuotas, la excepción puede valer <b>en todas</b> las cuotas o <b>solo en algunas</b>:</p>
    <ul>
        <li><b>En todas:</b> vale para el concepto entero, incluso para las cuotas que se agreguen después. Por ejemplo, una beca de todo el año.</li>
        <li><b>Solo en algunas:</b> marcás las cuotas una por una. Por ejemplo, un alumno que <b>entró a mitad de año</b> no paga los meses anteriores, o una familia que no paga un mes puntual.</li>
        <li>Atajo <b>Entró en…</b>: elegís el mes en que empezó y se marcan solas todas las cuotas anteriores.</li>
    </ul>
    <figure>
        <img src="{{ $img('33b-cobros-excepcion-algunas-cuotas') }}" alt="Excepción solo en algunas cuotas">
        <figcaption>Con <b>Entró en: Agosto</b> quedan marcadas de marzo a julio. Esos meses se ven como exentos y debe desde agosto.</figcaption>
    </figure>
    <p>Al lado del nombre se ve un resumen: <i>Exento</i>, <i>$ 1.500</i> o <i>Exento en 5 cuotas</i>. Para sacar la excepción, volvé a abrirla y elegí <b>Paga lo mismo que todos</b>.</p>

    <h3>12.6 Quién debe</h3>
    <p>Pestaña <b>Quién debe</b>: los alumnos con cuotas <b>vencidas</b> sin pagar, cuánto deben de cada concepto y de qué meses.</p>
    <ul>
        <li><b>Concepto:</b> para ver solo quién debe, por ejemplo, la carpeta o la salida.</li>
        <li><b>Incluir lo que todavía no venció:</b> suma también lo pendiente que vence más adelante.</li>
        <li><b>Excel:</b> baja la planilla con la misma información.</li>
        <li><b>Copiar lista:</b> copia un texto con cada alumno y lo que debe, listo para pegar en un mensaje.</li>
    </ul>
    <figure>
        <img src="{{ $img('34-cobros-quien-debe') }}" alt="Quién debe">
    </figure>
    <p>Desde la tarjeta de un concepto, el aviso en rojo (“8 deben cuotas vencidas”) abre esta misma lista filtrada por ese concepto.</p>

    <h3>12.7 Gastos y boletas</h3>
    <ol class="pasos">
        <li>Pestaña <b>Gastos</b> → <b>Nuevo gasto</b>.</li>
        <li>Escribí qué se compró o pagó, el <b>monto</b> y la <b>fecha</b>.</li>
        <li><b>Categoría</b> y <b>comercio</b> son opcionales. Las categorías que ya usaste se sugieren solas.</li>
        <li>En <b>Sale de</b>, elegí con qué plata se pagó: la de un <b>concepto</b> (se descuenta de su caja, por ejemplo el micro de la salida) o la <b>caja general del curso</b>.</li>
        <li>Subí la <b>foto o el PDF de la boleta</b> y tocá <b>Guardar</b>.</li>
    </ol>
    <figure>
        <img src="{{ $img('35-cobros-nuevo-gasto') }}" alt="Nuevo gasto">
    </figure>
    <p>La lista muestra el total por categoría, de qué caja salió cada gasto y su boleta (<b>Ver</b>). Los que no tienen boleta quedan marcados, para acordarse de pedirla. Con el lápiz se edita un gasto; si subís otra boleta, reemplaza a la anterior.</p>
    <figure>
        <img src="{{ $img('36-cobros-gastos') }}" alt="Lista de gastos">
    </figure>

    <h3>12.8 La ficha de cada alumno</h3>
    <p>Tocá el nombre de un alumno (en la grilla, en <b>Quién debe</b> o en <b>Pagos</b>) para ver su estado de cuenta: cuánto debe en total, cada cuota de cada concepto y todos sus pagos con los comprobantes. Desde ahí también se registra un pago, se anula uno, o se adjunta el comprobante a un pago que se cargó sin él (📎).</p>
    <figure>
        <img src="{{ $img('37-cobros-alumno') }}" alt="Ficha de un alumno">
    </figure>

    <div class="ojo">
        <b>Los comprobantes y las boletas son privados y no se borran</b>
        Solo los ven la maestra del curso y la dirección, con un link que vence a los 10 minutos. A diferencia de las fotos, <b>no se borran</b> al archivar el curso, porque son el respaldo de la plata.
    </div>
    <h3>12.9 Preguntas sobre cobros</h3>
    <p><b>Un alumno entró a mitad de año y le aparecen los meses anteriores como deuda.</b> Abrí su excepción (⚙) → <b>No paga (exento)</b> → <b>Solo en algunas</b> → en <b>Entró en…</b> elegí el mes en que empezó. Los meses anteriores dejan de contar como deuda (ver <a href="#cobros">12.5</a>).</p>
    <p><b>Un alumno se fue de la escuela.</b> Si lo quitás del curso, deja de aparecer en la grilla y en <b>Quién debe</b>. Sus pagos siguen registrados y su ficha se puede ver desde la pestaña <b>Pagos</b>.</p>
    <p><b>Una familia pagó de más.</b> No se puede cobrar más de lo que se debe. Registrá lo que corresponde y aplicá el resto a otro concepto (eligiendo <b>Varios</b>), o anotalo en <b>Observación</b>.</p>
    <p><b>Cambió el monto de la cooperadora desde julio.</b> En la grilla, tocá el nombre de cada mes desde julio y cambiá el monto. Si alguien ya había pagado uno de esos meses con el monto anterior, le va a quedar la diferencia como pago parcial.</p>
    <p><b>¿La dirección puede ver la plata de mi curso?</b> Sí, puede ver los cobros, gastos y comprobantes de todos los cursos de la escuela, pero no puede cargar ni modificar nada.</p>

    {{-- ===================================================================== --}}
    <h2 id="privacidad">13. Privacidad</h2>
    <ul>
        <li>Las fotos solo las ven la maestra del curso y la dirección de esa escuela. No hay ninguna dirección pública para verlas: cada vista usa un link que vence a los 10 minutos.</li>
        <li>Queda registrado quién vio cada foto y cuándo.</li>
        <li>Para subir una foto hay que confirmar la autorización de la familia. Se guarda quién la confirmó y cuándo.</li>
        <li>Al guardar, a las fotos se les borran los datos ocultos (ubicación GPS, modelo de la cámara).</li>
        <li>Los cursos archivados se limpian solos a los {{ $dias }} días.</li>
        <li>Los comprobantes de pago y las boletas también son privados: solo los ven la maestra del curso y la dirección, con links que vencen. No se borran al archivar el curso.</li>
        <li>No se registra nadie solo: todo el que entra fue invitado por la escuela.</li>
    </ul>
    <figure>
        <img src="{{ $img('26-equipo') }}" alt="Equipo de la escuela">
        <figcaption>La dirección ve quién tiene acceso a su escuela y lo puede dar de baja en cualquier momento.</figcaption>
    </figure>

    {{-- ===================================================================== --}}
    <h2 id="preguntas">14. Preguntas frecuentes</h2>
    <h3>No me llegó el mail de invitación</h3>
    <p>Revisá en Spam. Si no está, pedile a quien te invitó el <b>link de la invitación</b> (lo ve en pantalla al invitarte o con <b>Reenviar</b>) y abrilo directamente.</p>
    <h3>Me olvidé la contraseña</h3>
    <p>En la pantalla de entrada, <b>¿Olvidó su contraseña?</b>: te llega un mail para elegir otra.</p>
    <h3>No veo un curso</h3>
    <p>Revisá abajo a la izquierda el <b>Año lectivo</b> y, si trabajás en varias escuelas, la <b>Escuela</b>. Si sos maestra, solo ves los cursos que la dirección te asignó.</p>
    <h3>Un apellido largo no entra</h3>
    <p>En el editor, elegí el campo del apellido y marcá <b>Ajustar al ancho</b>: la letra se achica sola para cada alumno que lo necesite.</p>
    <h3>Me equivoqué de sexo en un alumno</h3>
    <p>Lápiz ✎ en la lista del curso → cambiá el sexo → Guardar. Su portada pasa a usar el otro diseño y cambia de hoja grupal.</p>
    <h3>El PDF dice “En proceso” y no termina</h3>
    <p>Esperá un minuto. Si sigue igual, avisale a quien administra el sistema: probablemente no está corriendo el proceso que genera los PDF (<code>queue:work</code>).</p>
    <h3>¿Puedo usar personajes de dibujos animados?</h3>
    <p>No. Los personajes con licencia no se pueden usar sin permiso. Usá los diseños base o imágenes propias.</p>

    <p style="margin-top:40px;color:var(--gris);font-size:13px">{{ config('app.name') }} · Manual actualizado el {{ now()->format('d/m/Y') }}</p>
</main>
</div>

<script>
    // El PDF espera a que estén cargadas todas las imágenes y letras.
    window.addEventListener('load', function () {
        (document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { window.__portadasListas = true; });
    });
</script>
</body>
</html>
