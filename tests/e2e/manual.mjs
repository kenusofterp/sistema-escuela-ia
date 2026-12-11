// Recorrido completo desde la base vacía, en Chrome real, para el manual:
// carga una escuela de ejemplo por la interfaz (como lo haría una persona) y
// saca las capturas que usa resources/views/manual/manual.blade.php
// (las de cobros, con tests/e2e/manual-cobros.mjs).
//
// Requisitos: base recién creada (php artisan migrate:fresh --seed), el
// superadmin del ejemplo, el servidor corriendo y la cola (queue:work).
//   php artisan portadas:crear-superadmin --email=admin@portadas.test --nombre="Admin" --password=ManualPortadas2026
//   node tests/e2e/manual.mjs http://127.0.0.1:8123
import puppeteer from 'puppeteer';
import fs from 'fs';
import path from 'path';
import os from 'os';
import { execFileSync } from 'child_process';
import { capturarCobros } from './manual-cobros.mjs';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const IMG = path.resolve('public/manual-img');
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'manual-'));
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const ADMIN = { email: process.env.ADMIN_EMAIL || 'admin@portadas.test', clave: process.env.ADMIN_CLAVE || 'ManualPortadas2026' };
const CLAVE = 'Ejemplo-2026!';
fs.mkdirSync(IMG, { recursive: true });

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1360, height: 860, deviceScaleFactor: 1 } });
const errores = [];
const esperar = (ms) => new Promise((r) => setTimeout(r, ms));
const paso = (t) => console.log('·', t);

/** Una sesión de navegador aparte por persona (como tres computadoras distintas). */
async function sesion() {
    const ctx = await browser.createBrowserContext();
    const page = await ctx.newPage();
    await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
    await page.evaluateOnNewDocument(() => { try { localStorage.setItem('flux.appearance', 'light'); } catch {} });
    page.on('pageerror', (e) => errores.push(e.message));
    page.on('console', (m) => m.type() === 'error' && !m.text().includes('favicon') && errores.push(m.text().slice(0, 160)));
    return page;
}

/** Helpers que corren dentro de la página. */
async function helpers(page) {
    await page.evaluate(() => {
        window.campo = (etiqueta, raiz = document) => {
            // Flux usa <ui-label> dentro de <ui-field>; también se aceptan <label> comunes.
            const l = [...raiz.querySelectorAll('ui-label, label, [data-flux-label]')].find((x) => x.textContent.trim().replace(/\s+/g, ' ').startsWith(etiqueta));
            if (!l) throw new Error('No encontré el campo ' + etiqueta);
            return l.closest('ui-field, [data-flux-field]').querySelector('input:not([type=hidden]), select, textarea');
        };
        window.llenar = (etiqueta, valor, raiz) => {
            const c = campo(etiqueta, raiz);
            c.value = valor;
            c.dispatchEvent(new Event('input', { bubbles: true }));
            c.dispatchEvent(new Event('change', { bubbles: true }));
        };
        window.boton = (texto, raiz = document) => {
            const bs = [...raiz.querySelectorAll('button, a')].filter((b) => b.offsetParent !== null || b.closest('dialog[open]'));
            const b = bs.find((x) => x.innerText.trim() === texto) || bs.find((x) => x.innerText.trim().includes(texto));
            if (!b) throw new Error('No encontré el botón ' + texto);
            b.click();
        };
        window.modal = () => document.querySelector('dialog[open]') || document;
    });
}

async function ir(page, ruta) {
    await page.goto(BASE + ruta, { waitUntil: 'networkidle0' });
    await helpers(page);
}

async function listo(page, ms = 400) {
    await page.waitForNetworkIdle({ idleTime: 300, timeout: 30000 }).catch(() => {});
    await esperar(ms);
    await helpers(page);
}

/**
 * Captura recortada al contenido: sin el espacio vacío de abajo y, salvo que
 * se pida el menú, sin la barra lateral (así en el PDF se lee más grande).
 */
async function foto(page, nombre, { elemento = null, completa = false, conMenu = false } = {}) {
    const destino = path.join(IMG, nombre + '.png');
    if (elemento) {
        const el = typeof elemento === 'string' ? await page.$(elemento) : elemento;
        await el.screenshot({ path: destino });
    } else if (completa) {
        await page.screenshot({ path: destino });
    } else {
        const clip = await page.evaluate((conMenu) => {
            const main = document.querySelector('[data-flux-main]');
            if (!main) return null;
            const r = main.getBoundingClientRect();
            let abajo = 0;
            for (const el of main.querySelectorAll('*')) {
                const b = el.getBoundingClientRect();
                if (b.width && b.height) abajo = Math.max(abajo, b.bottom);
            }
            const dlg = document.querySelector('dialog[open] > *, dialog[open]');
            if (dlg) abajo = Math.max(abajo, dlg.getBoundingClientRect().bottom);
            const x = conMenu ? 0 : r.left;
            return { x, y: 0, width: r.right - x, height: Math.ceil(Math.min(Math.max(abajo + 28, 320), 2400)) };
        }, conMenu);
        await page.screenshot({ path: destino, ...(clip ? { clip, captureBeyondViewport: true } : {}) });
    }
    paso('captura ' + nombre);
}

async function login(page, email, clave) {
    await ir(page, '/login');
    await page.type('input[type=email]', email);
    await page.type('input[type=password]', clave);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type=submit]')]);
    await helpers(page);
}

const linkInvitacion = (page) => page.$eval('[x-data] input[readonly]', (i) => i.value);

async function aceptarInvitacion(link, nombre, visible, capturar) {
    const p = await sesion();
    await p.goto(link, { waitUntil: 'networkidle0' });
    await helpers(p);
    await p.evaluate((n, v, c) => {
        llenar('Nombre y apellido', n);
        llenar('Nombre para las portadas', v);
        llenar('Contraseña', c);
        llenar('Repetir contraseña', c);
    }, nombre, visible, CLAVE);
    if (capturar) await foto(p, capturar);
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle0' }), p.evaluate(() => boton('Crear cuenta'))]);
    await p.browserContext().close();
}

// ---------------------------------------------------------------------------
// Material de ejemplo: logo, fotos ilustradas (no son chicos reales), CSV y ZIP
// ---------------------------------------------------------------------------
const varones = [['Acosta', 'Benjamín'], ['Duarte', 'Thiago'], ['Fernández', 'Mateo Joaquín'], ['Giménez', 'Santino'], ['Ramírez', 'Bautista'], ['Sosa', 'Felipe']];
const mujeres = [['Benítez', 'Isabella'], ['Cabrera', 'Emma'], ['González', 'Martina Sofía'], ['Morales', 'Catalina'], ['Ortiz', 'Olivia']];

{
    const p = await sesion();
    await p.goto('about:blank');
    const archivos = await p.evaluate((varones, mujeres) => {
        const png = (w, h, dibujar) => {
            const c = document.createElement('canvas');
            c.width = w;
            c.height = h;
            dibujar(c.getContext('2d'));
            return c.toDataURL('image/png').split(',')[1];
        };
        const out = {};
        // Logo de la escuela (inventado)
        out['logo.png'] = png(400, 400, (x) => {
            x.fillStyle = '#1e3a8a'; x.beginPath(); x.arc(200, 200, 190, 0, 7); x.fill();
            x.fillStyle = '#fbbf24'; x.beginPath(); x.moveTo(200, 70); x.lineTo(235, 165); x.lineTo(335, 165); x.lineTo(255, 225); x.lineTo(285, 320); x.lineTo(200, 262); x.lineTo(115, 320); x.lineTo(145, 225); x.lineTo(65, 165); x.lineTo(165, 165); x.fill();
            x.fillStyle = '#fff'; x.font = 'bold 54px sans-serif'; x.textAlign = 'center'; x.fillText('512', 200, 380);
        });
        // Retratos ilustrados
        const fondos = ['#bfdbfe', '#fde68a', '#bbf7d0', '#fbcfe8', '#ddd6fe', '#fed7aa', '#a5f3fc'];
        const pelos = ['#3f2a1d', '#6b4423', '#111827', '#a16207', '#7c2d12'];
        const caritas = (nena, i) => png(480, 600, (x) => {
            x.fillStyle = fondos[i % fondos.length]; x.fillRect(0, 0, 480, 600);
            x.fillStyle = '#3b82f6'; if (nena) x.fillStyle = '#ec4899';
            x.beginPath(); x.ellipse(240, 640, 220, 190, 0, 0, 7); x.fill();
            const pelo = pelos[i % pelos.length];
            if (nena) { x.fillStyle = pelo; x.beginPath(); x.ellipse(240, 300, 175, 220, 0, 0, 7); x.fill(); }
            x.fillStyle = '#f2c9a0'; x.beginPath(); x.ellipse(240, 280, 135, 160, 0, 0, 7); x.fill();
            x.fillStyle = pelo; x.beginPath(); x.ellipse(240, 170, 140, 80, 0, Math.PI, 0); x.fill();
            x.fillStyle = '#1f2937'; x.beginPath(); x.arc(190, 280, 14, 0, 7); x.arc(290, 280, 14, 0, 7); x.fill();
            x.strokeStyle = '#b45309'; x.lineWidth = 8; x.beginPath(); x.arc(240, 330, 50, 0.2, Math.PI - 0.2); x.stroke();
            x.fillStyle = 'rgba(244,114,182,.45)'; x.beginPath(); x.arc(165, 330, 22, 0, 7); x.arc(315, 330, 22, 0, 7); x.fill();
        });
        const slug = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '_');
        varones.forEach(([a, n], i) => (out['fotos/' + slug(a + ' ' + n) + '.png'] = caritas(false, i)));
        mujeres.forEach(([a, n], i) => (out['fotos/' + slug(a + ' ' + n) + '.png'] = caritas(true, i + 3)));
        out['fotos/IMG_20260311_0932.png'] = caritas(true, 5); // una que no coincide con nadie
        return out;
    }, varones, mujeres);
    fs.mkdirSync(path.join(TMP, 'fotos'), { recursive: true });
    for (const [n, b64] of Object.entries(archivos)) fs.writeFileSync(path.join(TMP, n), Buffer.from(b64, 'base64'));
    await p.browserContext().close();

    // La foto de Acosta se sube a mano (con el recorte); el resto va en el ZIP.
    fs.renameSync(path.join(TMP, 'fotos/acosta_benjamin.png'), path.join(TMP, 'foto-celular.png'));
    execFileSync('php', ['-r', `$z=new ZipArchive;$z->open($argv[1],ZipArchive::CREATE|ZipArchive::OVERWRITE);foreach(glob($argv[2].'/*.png') as $f){$z->addFile($f,basename($f));}$z->close();`, path.join(TMP, 'fotos.zip'), path.join(TMP, 'fotos')]);

    const filas = ['Apellido;Nombre;Sexo;Nombre en grilla']
        .concat(varones.slice(1).map(([a, n]) => `${a};${n};V;`))
        .concat(mujeres.map(([a, n]) => `${a};${n};M;`))
        .concat(['Pereyra;Lautaro;;']); // fila con error, para mostrar la vista previa
    fs.writeFileSync(path.join(TMP, 'alumnos.csv'), '\ufeff' + filas.join('\r\n'));
    paso('material de ejemplo listo en ' + TMP);
}

// ---------------------------------------------------------------------------
// 1. Superadmin: crea la escuela e invita a la directora
// ---------------------------------------------------------------------------
const admin = await sesion();
await login(admin, ADMIN.email, ADMIN.clave);
await ir(admin, '/admin/escuelas');
await foto(admin, '01-escuelas-vacia', { conMenu: true });
await admin.evaluate(() => {
    llenar('Nombre completo', 'Escuela N° 512 Juana Manso');
    llenar('Nombre corto', 'Esc. 512');
    llenar('Localidad', 'Posadas, Misiones');
});
await admin.evaluate(() => boton('Agregar escuela'));
await listo(admin);
// Al crearla se abre su ficha; para invitar desde la lista se vuelve a Escuelas.
await ir(admin, '/admin/escuelas');
await admin.evaluate(() => {
    const i = document.querySelector('input[wire\\:model^="emailDirectivo"]');
    i.value = 'directora@escuela512.edu.ar';
    i.dispatchEvent(new Event('input', { bubbles: true }));
});
await admin.evaluate(() => boton('Invitar'));
await listo(admin);
const linkDirectora = await linkInvitacion(admin);
await foto(admin, '02-escuela-creada-invitacion');

// ---------------------------------------------------------------------------
// 2. La directora acepta y completa los datos de la escuela
// ---------------------------------------------------------------------------
await aceptarInvitacion(linkDirectora, 'Graciela Benítez', 'Dir. Graciela Benítez', '03-aceptar-invitacion');
const dire = await sesion();
await login(dire, 'directora@escuela512.edu.ar', CLAVE);
await ir(dire, '/escuela/datos');
const inputLogo = await dire.$('input[type=file]');
await inputLogo.uploadFile(path.join(TMP, 'logo.png'));
await listo(dire, 1500);
await foto(dire, '04-datos-escuela');

// Invita a la maestra
await ir(dire, '/escuela/maestras');
await dire.evaluate(() => llenar('Email', 'mariana.lopez@gmail.com'));
await dire.evaluate(() => boton('Invitar'));
await listo(dire);
const linkMaestra = await linkInvitacion(dire);
await foto(dire, '05-invitar-maestra');
await aceptarInvitacion(linkMaestra, 'Mariana López', 'Seño Mariana', null);

// Alta del curso
await ir(dire, '/escuela/cursos');
await dire.evaluate(() => boton('Nuevo curso'));
await listo(dire);
await dire.evaluate(() => {
    const m = modal();
    llenar('División', 'A', m);
    const sel = campo('Maestra a cargo', m);
    sel.value = [...sel.options].find((o) => o.text.includes('Mariana')).value;
    sel.dispatchEvent(new Event('change', { bubbles: true }));
});
await foto(dire, '06-nuevo-curso');
await dire.evaluate(() => boton('Guardar', modal()));
await listo(dire);
await foto(dire, '07-cursos-lista');

// ---------------------------------------------------------------------------
// 3. Segunda escuela: la misma maestra trabaja también en otra
// ---------------------------------------------------------------------------
await ir(admin, '/admin/escuelas');
await admin.evaluate(() => {
    llenar('Nombre completo', 'Escuela N° 87 Domingo F. Sarmiento');
    llenar('Nombre corto', 'Esc. 87');
    llenar('Localidad', 'Garupá, Misiones');
});
await admin.evaluate(() => boton('Agregar escuela'));
await listo(admin);
await admin.evaluate(() => {
    const inputs = [...document.querySelectorAll('input[wire\\:model^="emailDirectivo"]')];
    const fila = inputs.find((i) => i.closest('tr').innerText.includes('Sarmiento'));
    fila.value = 'mariana.lopez@gmail.com';
    fila.dispatchEvent(new Event('input', { bubbles: true }));
    const rol = fila.closest('form').querySelector('select');
    rol.value = 'maestra';
    rol.dispatchEvent(new Event('change', { bubbles: true }));
    fila.closest('form').querySelector('button[type=submit]').click();
});
await listo(admin);
await foto(admin, '08-maestra-en-dos-escuelas');

// ---------------------------------------------------------------------------
// 4. La maestra: alumnos, importación, fotos
// ---------------------------------------------------------------------------
const seno = await sesion();
await login(seno, 'mariana.lopez@gmail.com', CLAVE);
await ir(seno, '/cursos');
await foto(seno, '09-mis-cursos', { conMenu: true });
await foto(seno, '09b-selector-escuela', { elemento: await seno.$('[data-flux-sidebar] .space-y-3, .space-y-3.px-2') });
const cursoUrl = await seno.$eval('a[href*="/cursos/"]', (a) => new URL(a.href).pathname);

await ir(seno, cursoUrl);
await foto(seno, '10-curso-vacio');
await seno.evaluate(() => boton('Agregar alumno'));
await listo(seno);
await seno.evaluate(() => {
    const m = modal();
    llenar('Apellido(s)', 'Acosta', m);
    llenar('Nombre(s)', 'Benjamín', m);
    m.querySelector('[value="varon"]').click();
});
await listo(seno, 300);
await foto(seno, '11-alumno-nuevo');
await seno.evaluate(() => boton('Guardar', modal()));
await listo(seno);

// Importar planilla
await ir(seno, cursoUrl + '/importar');
const inputPlanilla = await seno.$('input[type=file][accept=".xlsx,.ods,.csv"]');
await inputPlanilla.uploadFile(path.join(TMP, 'alumnos.csv'));
await listo(seno, 800);
await seno.evaluate(() => boton('Ver vista previa'));
await listo(seno);
await foto(seno, '12-importar-vista-previa');
await seno.evaluate(() => boton('Confirmar e inscribir'));
await listo(seno, 800);
await ir(seno, cursoUrl);
await foto(seno, '13-alumnos-cargados');

// Foto con recorte
await seno.evaluate(() => document.querySelector('li[data-alumno] button[title]').click());
await listo(seno, 800);
const inputFoto = await seno.$('input[type=file][accept="image/jpeg,image/png,image/webp"]');
await inputFoto.uploadFile(path.join(TMP, 'foto-celular.png'));
await seno.waitForSelector('.cropper-container', { timeout: 8000 });
await esperar(500);
await seno.evaluate(() => [...document.querySelectorAll('dialog[open] [data-flux-checkbox], dialog[open] ui-checkbox')][0].click());
await esperar(300);
await foto(seno, '14-foto-recorte');
await seno.evaluate(() => boton('Guardar foto', modal()));
await listo(seno, 2500);

// ZIP de fotos
await ir(seno, cursoUrl + '/importar');
const inputZip = await seno.$('input[type=file][accept=".zip"]');
await inputZip.uploadFile(path.join(TMP, 'fotos.zip'));
await listo(seno, 1500);
await seno.evaluate(() => [...document.querySelectorAll('[data-flux-checkbox], ui-checkbox')].at(-1).click());
await esperar(300);
await seno.evaluate(() => boton('Subir fotos'));
await listo(seno, 2000);
await foto(seno, '15-zip-resultado');
await ir(seno, cursoUrl);
await foto(seno, '16-alumnos-con-fotos');

// ---------------------------------------------------------------------------
// 5. Diseños, editor, PDF, historial, biblioteca
// ---------------------------------------------------------------------------
await ir(seno, cursoUrl + '/disenos');
await esperar(2500);
await foto(seno, '17-disenos');
await ir(seno, cursoUrl + '/disenos/varon/portada');
await esperar(2000);
await seno.evaluate(() => {
    const d = Alpine.$data(document.querySelector('[x-data]'));
    const t = d.layout.elementos.find((e) => e.tipo === 'campo' && e.valor === '{apellido}') || d.layout.elementos[0];
    d.seleccionar(t.id);
});
await esperar(500);
await foto(seno, '18-editor', { completa: true });
await ir(seno, cursoUrl + '/disenos/mujer/grupal');
await esperar(2500);
await foto(seno, '19-editor-grupal', { completa: true });

await ir(seno, cursoUrl + '/generar');
await esperar(2000);
await foto(seno, '20-generar');
const urlPortada = await seno.$eval('iframe', (f) => f.src);
await seno.evaluate(() => boton('Todo el curso'));
for (let i = 0; i < 60; i++) {
    await esperar(1000);
    if (await seno.evaluate(() => [...document.querySelectorAll('a')].some((a) => a.innerText.includes('Descargar')))) break;
}
await helpers(seno);
await foto(seno, '21-generado');

// Así quedan las hojas (la misma vista que va al PDF)
const hoja = await sesion();
await hoja.setViewport({ width: 1123, height: 794 });
for (const p of await seno.browserContext().cookies()) await hoja.browserContext().setCookie(p);
await hoja.goto(urlPortada, { waitUntil: 'networkidle0' });
await esperar(1500);
await foto(hoja, '22-hoja-portada', { completa: true });
await hoja.goto(urlPortada.replace(/hoja=portada&alumno=\d+/, 'hoja=grupal&sexo=mujer'), { waitUntil: 'networkidle0' });
await esperar(1500);
await foto(hoja, '23-hoja-grupal', { completa: true });
await hoja.browserContext().close();

await ir(seno, cursoUrl + '/historial');
await foto(seno, '24-historial');
await ir(seno, '/biblioteca');
await foto(seno, '25-biblioteca');

// ---------------------------------------------------------------------------
// 6. Directora: equipo y cambio de año
// ---------------------------------------------------------------------------
await ir(dire, '/escuela/maestras');
await foto(dire, '26-equipo');
await ir(dire, cursoUrl + '/promover');
await foto(dire, '27-pasar-de-anio');

// ---------------------------------------------------------------------------
// 7. La maestra: cobros y gastos (carga el ejemplo y saca las capturas 28 a 37)
// ---------------------------------------------------------------------------
errores.push(...(await capturarCobros({ browser, base: BASE, email: 'mariana.lopez@gmail.com', clave: CLAVE, img: IMG, log: paso })));

console.log(errores.length ? 'ERRORES JS:\n' + errores.join('\n') : 'sin errores de JS');
await browser.close();
fs.rmSync(TMP, { recursive: true, force: true });
