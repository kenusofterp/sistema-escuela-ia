# Operación del sistema de portadas

Notas para instalar y mantener el sistema en un servidor. El hosting todavía no está definido; esto aplica a cualquier VPS (Linux o Windows).

## Procesos que tienen que estar corriendo

| Proceso | Para qué | Comando |
|---|---|---|
| Web | La aplicación | PHP-FPM + Nginx (o `php artisan serve` solo en desarrollo) |
| Cola | Generar los PDF | `php artisan queue:work --timeout=320 --tries=1` (con supervisor en Linux, NSSM en Windows) |
| Scheduler | Purga diaria de fotos y PDF de cursos archivados (03:00) | cron `* * * * * php artisan schedule:run` (Programador de tareas en Windows) |

En desarrollo, `composer run dev` levanta la web, Vite y la cola juntos.

## Generación de PDF

- **Por defecto, Browsershot.** Necesita Node y Chrome o Chromium. Se configura en `.env`:
  - `PDF_RENDERER=browsershot`
  - `BROWSERSHOT_CHROME_PATH` con la ruta del ejecutable (en Windows, el Chrome instalado: el que baja Puppeteer lo bloquea Application Control).
- **Alternativa, Gotenberg** (un contenedor Docker), para servidores donde no se puede instalar Chrome. Se configura con:
  - `PDF_RENDERER=gotenberg`
  - `GOTENBERG_URL=http://gotenberg:3000`
- Para probar que la generación funciona de punta a punta: `php vendor/bin/pest --group=pdf`. Genera un PDF real de 27 hojas y controla que tarde menos de 60 s.

## Subida de archivos

El ZIP de fotos puede pesar decenas de MB. En `php.ini`:

```ini
upload_max_filesize = 100M
post_max_size = 110M
memory_limit = 512M
```

En Nginx, además: `client_max_body_size 110m;`.

La aplicación acepta hasta 100 MB por archivo (`config/livewire.php`).

## Privacidad de las fotos (menores)

- Fotos, logos y PDF están en el disco **privado** (`storage/app/private`). Solo se sirven con URL firmada que vence a los 10 minutos, después de controlar los permisos.
- Cada vez que alguien ve una foto queda registrado en `accesos_archivos`.
- Para subir una foto hay que marcar la autorización de la familia. Se guarda la fecha y quién la marcó.
- Al guardar, las fotos se recortan a 600 × 750 y se les borran los metadatos EXIF (GPS, cámara).
- Cuando el directivo archiva un curso, a los 60 días (`portadas.dias_retencion_archivado`) `portadas:purgar-archivados` borra:
  - los PDF del curso;
  - las fotos de los alumnos que ya no siguen en la escuela.

  Para ver qué borraría sin borrar nada: `php artisan portadas:purgar-archivados --simular`.

## Cobros y gastos

- Los comprobantes de pago y las boletas de gastos están en `storage/app/private/cobros/{escuela}/{curso}/`. Se sirven con URL firmada a quien ve el curso: la maestra a cargo y la dirección.
- Solo la maestra a cargo carga y modifica cobros (`CursoPolicy::gestionarCobros`). La dirección solo los ve.
- **No se purgan** al archivar el curso, porque son registros contables. Tienen que entrar en el backup de archivos.
- Las fotos de comprobantes se re-codifican a JPG (máximo 2400 px, sin EXIF). Los PDF se guardan tal cual. El límite es de 10 MB por archivo.
- Los montos se guardan en centavos enteros. Anular un pago es un soft delete: queda en la base con `deleted_at`.
- Los conceptos con `se_repite` (todos los años) se copian al pasar de año (`PromoverCurso`, opción `copiarCobros`) con `CopiarConceptosQueSeRepiten`. Un curso nuevo también los puede traer de un curso del año anterior con el botón **Traer**. No se copian pagos ni excepciones.
- Excepciones: `ajustes_alumno_concepto` vale para todas las cuotas del concepto; `ajustes_alumno_cuota` vale para cuotas puntuales y tiene prioridad. Las dos se guardan con `GuardarExcepcion`, que reemplaza la anterior del alumno en ese concepto.
- Las fechas de cobros usan el componente `<x-fecha>` (dd/mm/aaaa con `x-mask`), porque el `<input type="date">` nativo sigue el idioma del navegador.

## Backups (pendiente de configurar con el hosting)

Plan recomendado:

1. **Base de datos:** `pg_dump` diario comprimido:
   ```sh
   pg_dump -Fc -U usuario escuela_db > backup_$(date +%F).dump
   ```
2. **Archivos:** `spatie/laravel-backup` sobre `storage/app/private`, con zip cifrado. Hay que poner la contraseña en `.env`:
   ```sh
   composer require spatie/laravel-backup
   php artisan vendor:publish --provider="Spatie\Backup\BackupServiceProvider"
   ```
   En `config/backup.php`:
   - `'password' => env('BACKUP_ARCHIVE_PASSWORD')`
   - `'encryption' => 'default'`
   - `source.files.include = [storage_path('app/private')]`
   - el destino: un disco S3 o similar, **fuera del servidor**.

   Agendarlo en `routes/console.php`:
   ```php
   Schedule::command('backup:clean')->daily()->at('01:00');
   Schedule::command('backup:run')->daily()->at('01:30');
   ```
3. **Retención:** 7 diarios y 4 semanales. Si el backup guarda fotos por más tiempo que la purga de 60 días, hay que avisarlo en la política de privacidad, o excluir las fotos del backup de largo plazo.
4. **Prueba de restauración:** una vez por trimestre.

## Pruebas

```sh
php vendor/bin/pest                    # toda la suite (necesita la base escuela_db_test en PostgreSQL)
php vendor/bin/pest --exclude-group=pdf  # sin el PDF real (más rápido)
php artisan serve --port=8123          # en otra terminal, con la base de demo: php artisan migrate:fresh --seed
node tests/e2e/editor.mjs http://127.0.0.1:8123 <carpeta-capturas>   # editor visual en Chrome
node tests/e2e/fotos.mjs  http://127.0.0.1:8123 <carpeta-capturas>   # recorte y subida de fotos
node tests/e2e/cobros.mjs http://127.0.0.1:8123 <email> <clave> <cursoId> <archivo.pdf> <archivo.jpg> <carpeta-capturas>   # cobros (usar un curso vacío de prueba)
node tests/e2e/manual-cobros.mjs http://127.0.0.1:8123 <email> <clave>   # capturas 28 a 37 del manual (si el curso no tiene cobros, carga el ejemplo; manual.mjs lo llama al final)
```

Usuarios de demo (contraseña `password`):

| Usuario | Rol |
|---|---|
| `admin@portadas.test` | superadmin |
| `directivo@irigoyen.test` | directivo |
| `mariana@irigoyen.test` | maestra |
