// Capturas de la sección "Cobros y gastos" del manual (public/manual-img/28..37-cobros-*.png).
//
// manual.mjs lo llama al final del recorrido completo. También se puede correr solo,
// con una maestra que tenga un curso con alumnos, Cooperadora y Carpeta cargadas:
//   node tests/e2e/manual-cobros.mjs http://127.0.0.1:8000 email clave
// Usa eventos DOM sintéticos y la API de Livewire ($wire): el input CDP de Puppeteer falla en este Chrome.
import puppeteer from 'puppeteer';
import fs from 'fs';
import path from 'path';
import os from 'os';
import { fileURLToPath } from 'url';

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

export async function capturarCobros({ browser, base, email, clave, img = path.resolve('public/manual-img'), log = console.log }) {
    const errores = [];
    const ctx = await browser.createBrowserContext();
    const page = await ctx.newPage();
    await page.setViewport({ width: 1360, height: 1150, deviceScaleFactor: 1 });
    await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
    await page.evaluateOnNewDocument(() => { try { localStorage.setItem('flux.appearance', 'light'); } catch {} });
    page.on('pageerror', (e) => errores.push(e.message));

    const ir = (ruta) => page.goto(base + ruta, { waitUntil: 'networkidle0' });
    const listo = async (ms = 500) => { await page.waitForNetworkIdle({ idleTime: 300, timeout: 30000 }).catch(() => {}); await esperar(ms); };
    const wire = (nombre, js) => page.evaluate(async (nombre, js) => {
        const c = Livewire.all().find((c) => c.name === nombre);
        return new Function('$wire', `return (async () => { ${js} })()`)(c.$wire);
    }, nombre, js);

    /** Misma captura que manual.mjs: recortada al contenido, sin la barra lateral salvo que se pida. */
    async function foto(nombre, { conMenu = false } = {}) {
        const clip = await page.evaluate((conMenu) => {
            const main = document.querySelector('[data-flux-main]');
            const r = main.getBoundingClientRect();
            let abajo = 0;
            for (const el of main.querySelectorAll('*')) {
                const b = el.getBoundingClientRect();
                if (b.width && b.height && getComputedStyle(el).position !== 'fixed') abajo = Math.max(abajo, b.bottom);
            }
            const dlg = document.querySelector('dialog[open] > *, dialog[open]');
            if (dlg) abajo = Math.max(abajo, dlg.getBoundingClientRect().bottom);
            const x = conMenu ? 0 : r.left;
            return { x, y: 0, width: r.right - x, height: Math.ceil(Math.min(Math.max(abajo + 28, 320), 2400)) };
        }, conMenu);
        await page.screenshot({ path: path.join(img, nombre + '.png'), clip, captureBeyondViewport: true });
        log('· captura ' + nombre);
    }

    /**
     * Ejemplo de un año de cobros: Cooperadora mensual de $3.000 (marzo a diciembre, vence el 10)
     * y Carpeta de $8.000 que venció el 30/4. Casi todos están al día; algunos deben.
     * Se carga todo con las mismas acciones que usa la maestra en pantalla.
     */
    async function cargarEjemplo() {
        const anio = Number(await page.$eval('[data-flux-main] h1, [data-flux-main] [data-flux-heading]', (h) => h.textContent.match(/\d{4}/)?.[0] || new Date().getFullYear()));
        await wire('cobros.curso', `await $wire.nuevoConcepto(); $wire.nombre = 'Cooperadora'; $wire.tipo = 'mensual'; $wire.monto = '3000'; $wire.se_repite = true;
            $wire.mes_desde = 3; $wire.mes_hasta = 12; $wire.dia_vencimiento = '10'; await $wire.guardarConcepto();`);
        await wire('cobros.curso', `await $wire.nuevoConcepto(); $wire.nombre = 'Carpeta'; $wire.tipo = 'unico'; $wire.monto = '8000';
            $wire.color = 'emerald'; $wire.vencimiento = '${anio}-04-30'; await $wire.guardarConcepto();`);
        await listo();
        const enlaces = await page.$$eval('a[href*="/cobros/concepto/"]', (as) => Object.fromEntries(as.map((a) => [a.textContent.trim(), a.href]).filter(([t]) => t)));

        // Cooperadora: hasta qué mes pagó cada uno (por apellido); Ortiz exenta y Sosa paga la mitad (hermanos)
        const hasta = { Acosta: 11, Duarte: 12, Fernández: 8, Giménez: 11, Ramírez: 11, Sosa: 11, Benítez: 12, Cabrera: 6, González: 11, Morales: 11, Ortiz: 0 };
        await page.goto(enlaces.Cooperadora, { waitUntil: 'networkidle0' });
        const coopeId = enlaces.Cooperadora.match(/concepto\/(\d+)/)[1];
        const alumnos = await page.$$eval('tbody tr[wire\\:key^="fila-"]', (trs) => trs.map((t) => ({ id: t.getAttribute('wire:key').slice(5), apellido: t.querySelector('a').textContent.split(',')[0].trim() })));
        for (const a of alumnos) {
            if (a.apellido === 'Ortiz') {
                await wire('cobros.concepto', `await $wire.abrirAjuste(${a.id}); $wire.ajusteTipo = 'exento'; $wire.ajusteMotivo = 'Beca de la cooperadora'; await $wire.guardarAjuste();`);
                continue;
            }
            const cuota = a.apellido === 'Sosa' ? 1500 : 3000;
            if (a.apellido === 'Sosa') {
                await wire('cobros.concepto', `await $wire.abrirAjuste(${a.id}); $wire.ajusteTipo = 'monto'; $wire.ajusteMonto = '1500'; $wire.ajusteMotivo = 'Hermanos en 3° y 5°'; await $wire.guardarAjuste();`);
            }
            const meses = (hasta[a.apellido] ?? 11) - 2;
            // En dos pagos: marzo a junio y el resto
            for (const [n, medio, fecha] of [[Math.min(4, meses), 'efectivo', `${anio}-03-06`], [meses - 4, 'transferencia', `${anio}-07-08`]]) {
                if (n <= 0) continue;
                await wire('cobros.registrar-pago', `await $wire.abrir(${a.id}, ${coopeId}); $wire.monto = '${n * cuota}'; await $wire.repartir(); $wire.medio = '${medio}'; $wire.fecha = '${fecha}'; await $wire.guardar();`);
            }
        }
        await page.keyboard.press('Escape');

        // Carpeta: Fernández no pagó y Cabrera pagó la mitad
        const carpetaId = enlaces.Carpeta.match(/concepto\/(\d+)/)[1];
        for (const a of alumnos) {
            if (a.apellido === 'Fernández') continue;
            await wire('cobros.registrar-pago', `await $wire.abrir(${a.id}, ${carpetaId}); $wire.monto = '${a.apellido === 'Cabrera' ? 4000 : 8000}'; await $wire.repartir();
                $wire.medio = 'efectivo'; $wire.fecha = '${anio}-04-15'; await $wire.guardar();`);
        }
        await page.keyboard.press('Escape');

        // Gastos
        await ir(cursoUrl + '?tab=gastos');
        const gastos = [
            ['Carpetas tapa dura x 11', '6.050', 'Librería', 'Librería Mitre', `${anio}-04-20`, 'Carpeta', true],
            ['Fotocopias del cuadernillo', '1.800', 'Fotocopias', 'Copias Centro', `${anio}-06-02`, '', true],
            ['Golosinas día de la primavera', '2.500', 'Festejos', '', `${anio}-09-21`, 'Cooperadora', false],
        ];
        for (const [desc, monto, cat, prov, fecha, concepto, conBoleta] of gastos) {
            await wire('cobros.curso', `await $wire.nuevoGasto(); $wire.g_descripcion = ${JSON.stringify(desc)}; $wire.g_monto = '${monto}';
                $wire.g_categoria = '${cat}'; $wire.g_proveedor = '${prov}'; $wire.g_fecha = '${fecha}';`);
            if (concepto) {
                const v = await page.$$eval('select[wire\\:model="g_concepto_id"] option', (os, c) => os.find((o) => o.textContent.trim() === c).value, concepto);
                await wire('cobros.curso', `$wire.g_concepto_id = '${v}';`);
            }
            if (conBoleta) {
                await (await page.$('input[type=file][wire\\:model="g_comprobante"]')).uploadFile(archivoBoleta);
                await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.curso')?.$wire.g_comprobante, { timeout: 10000 });
            }
            await wire('cobros.curso', `await $wire.guardarGasto();`);
            await listo(200);
        }
    }

    // Un comprobante de ejemplo para subir (dibujado, no es real).
    const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'manual-cobros-'));
    const archivo = path.join(tmp, 'transferencia-cabrera.png');
    await page.goto('about:blank');
    const png = await page.evaluate(() => {
        const c = document.createElement('canvas'); c.width = 540; c.height = 760;
        const x = c.getContext('2d');
        x.fillStyle = '#f5f7fa'; x.fillRect(0, 0, 540, 760);
        x.fillStyle = '#1e40af'; x.fillRect(0, 0, 540, 90);
        x.fillStyle = '#fff'; x.font = 'bold 26px sans-serif'; x.fillText('Transferencia enviada', 30, 55);
        x.fillStyle = '#111'; x.font = '22px sans-serif';
        ['Para: Cooperadora 1° A', 'Concepto: Cooperadora', 'Importe: $ 9.000'].forEach((t, i) => x.fillText(t, 30, 160 + i * 50));
        return c.toDataURL('image/png').split(',')[1];
    });
    fs.writeFileSync(archivo, Buffer.from(png, 'base64'));
    const archivoBoleta = path.join(tmp, 'boleta-micro.png');
    fs.writeFileSync(archivoBoleta, Buffer.from(png, 'base64'));

    // Entrar
    await ir('/login');
    await page.type('input[type=email]', email);
    await page.type('input[type=password]', clave);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type=submit]')]);

    await ir('/cobros');
    const cursoUrl = await page.$eval('a[href*="/cobros"][href*="/cursos/"]', (a) => new URL(a.href).pathname);

    // 0. Si el curso no tiene cobros, se carga el ejemplo por la interfaz (como en el recorrido del manual)
    await ir(cursoUrl);
    if (!(await page.$('a[href*="/cobros/concepto/"]'))) {
        log('· cargando el ejemplo de cobros');
        await cargarEjemplo();
    }

    // 1. Resumen de todos los cursos (con el menú)
    await ir('/cobros');
    await foto('28-cobros-cursos', { conMenu: true });

    // 2. Nuevo concepto: una salida con fecha límite
    await ir(cursoUrl);
    await wire('cobros.curso', `await $wire.nuevoConcepto(); $wire.nombre = 'Salida a la granja'; $wire.monto = '6.500'; $wire.color = 'amber'; await $wire.$refresh();`);
    await listo();
    // La fecha se escribe en el campo dd/mm/aaaa (como lo hace la maestra): dentro de 9 días
    const f = new Date(Date.now() + 9 * 864e5);
    const dd = String(f.getDate()).padStart(2, '0'), mm = String(f.getMonth() + 1).padStart(2, '0'), aaaa = String(f.getFullYear());
    await page.evaluate((digitos) => {
        const i = document.querySelector('dialog[open] input[placeholder="dd/mm/aaaa"]');
        i.focus();
        i.value = digitos;
        i.dispatchEvent(new Event('input', { bubbles: true }));
        i.dispatchEvent(new Event('blur', { bubbles: true }));
    }, dd + mm + aaaa);
    await listo();
    const enCampo = await page.$eval('dialog[open] input[placeholder="dd/mm/aaaa"]', (i) => i.value);
    const enServidor = await wire('cobros.curso', `return $wire.vencimiento;`);
    if (enCampo !== `${dd}/${mm}/${aaaa}` || enServidor !== `${aaaa}-${mm}-${dd}`) errores.push(`fecha: campo "${enCampo}", servidor "${enServidor}"`);
    await foto('29-cobros-nuevo-concepto');
    await wire('cobros.curso', `await $wire.guardarConcepto();`);
    await listo();
    const tarjeta = await page.$$eval('a[href*="/cobros/concepto/"]', (as) => as.find((a) => a.textContent.includes('granja')).closest('div.rounded-xl').innerText);
    if (!tarjeta.includes(`vence ${dd}/${mm}/${aaaa}`)) errores.push('la tarjeta no muestra el vencimiento: ' + tarjeta.slice(0, 120));
    await foto('30-cobros-conceptos');

    // 3. Grilla de la Cooperadora y registrar pago desde una celda
    const coope = await page.$$eval('a[href*="/cobros/concepto/"]', (as) => as.find((a) => a.textContent.trim() === 'Cooperadora').href);
    // Más ancho para que entren los diez meses
    await page.setViewport({ width: 1660, height: 1150, deviceScaleFactor: 1 });
    await page.goto(coope, { waitUntil: 'networkidle0' });
    await foto('31-cobros-grilla');
    await page.evaluate(() => {
        const fila = [...document.querySelectorAll('tbody tr')].find((t) => t.textContent.includes('Cabrera'));
        fila.querySelector('td:not(:first-child) button[wire\\:click*="registrar-pago"]').click();
    });
    await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.registrar-pago')?.$wire.monto !== '', { timeout: 8000 });
    await wire('cobros.registrar-pago', `$wire.monto = '9000'; await $wire.repartir();`);
    const input = await page.$('input[type=file][wire\\:model="comprobante"]');
    await input.uploadFile(archivo);
    await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.registrar-pago')?.$wire.comprobante, { timeout: 10000 });
    await listo();
    await foto('32-cobros-registrar-pago');
    await wire('cobros.registrar-pago', `await $wire.guardar();`);
    await listo();

    // 4. Excepciones. Felipe Sosa paga otro monto en todas las cuotas (se muestra tal cual está guardado).
    const fila = (apellido) => page.$$eval('tbody tr', (trs, ap) => trs.find((t) => t.textContent.includes(ap)).getAttribute('wire:key').replace('fila-', ''), apellido);
    await wire('cobros.concepto', `await $wire.abrirAjuste(${await fila('Sosa')});`);
    await listo();
    await foto('33-cobros-excepcion');
    await page.keyboard.press('Escape');
    await listo();
    // Solo en algunas cuotas, con el atajo "entró en agosto" (se muestra, no se guarda)
    await wire('cobros.concepto', `await $wire.abrirAjuste(${await fila('Cabrera')}); $wire.ajusteTipo = 'exento'; $wire.ajusteAlcance = 'algunas'; $wire.ajusteMotivo = 'Entró en agosto'; await $wire.$refresh();`);
    await listo();
    await page.evaluate(() => {
        const sel = [...document.querySelectorAll('dialog[open] select')].find((s) => s.closest('[data-flux-field]')?.textContent.includes('entró en'));
        sel.value = [...sel.options].find((o) => o.textContent.trim() === 'Agosto').value;
        sel.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await listo();
    const marcadas = await page.$$eval('dialog[open] input[type=checkbox]:checked', (cs) => cs.map((c) => c.closest('label').textContent.trim()));
    if (marcadas.join(',') !== 'Marzo,Abril,Mayo,Junio,Julio') errores.push('atajo "entró en agosto" marcó: ' + marcadas.join(','));
    await foto('33b-cobros-excepcion-algunas-cuotas');
    await page.keyboard.press('Escape');
    await listo();

    await page.setViewport({ width: 1360, height: 1150, deviceScaleFactor: 1 });

    // 5. Quién debe
    await ir(cursoUrl + '?tab=morosos');
    await foto('34-cobros-quien-debe');

    // 6. Gastos: el modal con una boleta y la lista
    await ir(cursoUrl + '?tab=gastos');
    await wire('cobros.curso', `await $wire.nuevoGasto(); $wire.g_descripcion = 'Micro a la granja'; $wire.g_monto = '45.000'; $wire.g_categoria = 'Transporte'; $wire.g_proveedor = 'Transportes Garupá';`);
    const granja = await page.$$eval('select[wire\\:model="g_concepto_id"] option', (os) => os.find((o) => o.textContent.includes('granja')).value);
    await wire('cobros.curso', `$wire.g_concepto_id = '${granja}';`);
    const boleta = await page.$('input[type=file][wire\\:model="g_comprobante"]');
    await boleta.uploadFile(archivoBoleta);
    await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.curso')?.$wire.g_comprobante, { timeout: 10000 });
    await listo();
    await foto('35-cobros-nuevo-gasto');
    await page.keyboard.press('Escape'); // no se guarda: la salida todavía no se pagó
    await listo();
    await foto('36-cobros-gastos');

    // 7. Ficha de un alumno
    await ir(cursoUrl + '?tab=pagos');
    const cabrera = await page.$$eval('a[href*="/cobros/alumno/"]', (as) => as.find((a) => a.textContent.includes('Cabrera')).href);
    await page.goto(cabrera, { waitUntil: 'networkidle0' });
    await foto('37-cobros-alumno');

    await ctx.close();
    fs.rmSync(tmp, { recursive: true, force: true });
    return errores;
}

// Uso directo
if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const [BASE, EMAIL, CLAVE] = process.argv.slice(2);
    const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
    const errores = await capturarCobros({ browser, base: BASE, email: EMAIL, clave: CLAVE });
    console.log(errores.length ? 'ERRORES JS:\n' + errores.join('\n') : 'sin errores de JS');
    await browser.close();
}
