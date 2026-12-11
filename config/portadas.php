<?php

return [

    /*
    | Hoja A4 apaisada, en milímetros. Todo el layout se guarda en mm.
    */
    'hoja' => ['ancho_mm' => 297, 'alto_mm' => 210],

    /*
    | Fuentes decorativas instaladas como .woff2 en public/fonts/portadas
    | (licencia OFL, de Fontsource). El editor solo ofrece estas.
    | clave => [nombre CSS, [peso => archivo]]
    */
    'fuentes' => [
        'Bungee' => ['bungee-400.woff2', null],
        'Luckiest Guy' => ['luckiest-guy-400.woff2', null],
        'Chewy' => ['chewy-400.woff2', null],
        'Fredoka' => ['fredoka-400.woff2', 'fredoka-700.woff2'],
        'Baloo 2' => ['baloo-2-400.woff2', 'baloo-2-700.woff2'],
        'Nunito' => ['nunito-400.woff2', 'nunito-700.woff2'],
        'Patrick Hand' => ['patrick-hand-400.woff2', null],
        'Pacifico' => ['pacifico-400.woff2', null],
    ],

    'fuente_por_defecto' => 'Fredoka',

    /*
    | Campos dinámicos. La etiqueta es lo que ve la maestra en el editor.
    */
    'campos' => [
        '{apellido}' => 'Apellido del alumno',
        '{nombre}' => 'Nombre del alumno',
        '{apellido_nombre}' => 'Apellido, Nombre',
        '{nombre_grilla}' => 'Nombre corto del alumno',
        '{seño}' => 'Nombre de la maestra (Seño ...)',
        '{escuela}' => 'Nombre de la escuela',
        '{escuela_corto}' => 'Nombre corto de la escuela',
        '{localidad}' => 'Localidad',
        '{curso}' => 'Curso (1° A)',
        '{turno}' => 'Turno',
        '{anio}' => 'Año lectivo',
    ],

    /*
    | Campos que solo tienen sentido en la portada individual.
    */
    'campos_solo_portada' => ['{apellido}', '{nombre}', '{apellido_nombre}', '{nombre_grilla}'],

    /*
    | Grilla de la hoja grupal: hasta N alumnos => filas x columnas.
    | Por encima del último tramo no se genera (se avisa antes).
    */
    'grilla_tramos' => [
        ['hasta' => 8, 'filas' => 2, 'columnas' => 4],
        ['hasta' => 15, 'filas' => 3, 'columnas' => 5],
        ['hasta' => 24, 'filas' => 4, 'columnas' => 6],
        ['hasta' => 30, 'filas' => 5, 'columnas' => 6],
        ['hasta' => 36, 'filas' => 6, 'columnas' => 6],
    ],

    /*
    | Fotos de alumnos: tamaño final guardado (proporción 4:5).
    */
    'foto' => ['ancho_px' => 600, 'alto_px' => 750],

    /*
    | Minutos de validez de las URLs firmadas de fotos, logos e imágenes.
    */
    'url_firmada_minutos' => 10,

    /*
    | Días que se conservan fotos y PDFs después de archivar un curso.
    */
    'dias_retencion_archivado' => 60,

    /*
    | Generador de PDF: browsershot (Chromium local) o gotenberg (servicio HTTP).
    */
    'pdf' => [
        'renderer' => env('PDF_RENDERER', 'browsershot'),
        'node_binary' => env('BROWSERSHOT_NODE_BINARY'),
        'npm_binary' => env('BROWSERSHOT_NPM_BINARY'),
        'chrome_path' => env('BROWSERSHOT_CHROME_PATH'),
        'timeout' => (int) env('PDF_TIMEOUT', 120),
        'gotenberg_url' => env('GOTENBERG_URL', 'http://localhost:3000'),
    ],
];
