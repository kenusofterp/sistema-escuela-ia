// Prueba de humo del módulo de cobros: conceptos, pago con comprobante, exento, gasto con boleta, morosos y Excel.
// Uso: node tests/e2e/cobros.mjs baseUrl email password cursoId archivoPdf archivoJpg [carpetaCapturas]
// Usa la API de Livewire ($wire) y eventos DOM sintéticos (el input CDP de Puppeteer falla en este Chrome).
import puppeteer from 'puppeteer';

const [BASE, EMAIL, PASS, CURSO, PDF, JPG, OUT = '.'] = process.argv.slice(2);
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1400, height: 950 } });
const page = await browser.newPage();
await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
const errores = [];
page.on('pageerror', (e) => errores.push('pageerror: ' + e.message + ' @ ' + page.url()));
page.on('response', (res) => { if (res.status() >= 500) errores.push(`${res.status()} ${res.url()}`); });
const r = {};
const check = (n, ok, d) => (r[n] = ok ? 'OK' : 'FALLA ' + JSON.stringify(d));
const esperar = (ms) => new Promise((x) => setTimeout(x, ms));
const wire = (nombre, js) => page.evaluate(async (nombre, js) => {
    const c = Livewire.all().find((c) => c.name === nombre);
    const fn = new Function('$wire', `return (async () => { ${js} })()`);
    return fn(c.$wire);
}, nombre, js);
const hoy = new Date();
const ayer = new Date(hoy.getTime() - 86400000).toISOString().slice(0, 10);

await page.goto(BASE + '/login');
await page.type('input[type=email]', EMAIL);
await page.type('input[type=password]', PASS);
await page.click('button[type=submit]');
await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });

// 1. Conceptos
await page.goto(`${BASE}/cursos/${CURSO}/cobros`, { waitUntil: 'networkidle0' });
await wire('cobros.curso', `await $wire.nuevoConcepto(); $wire.nombre='Cooperadora'; $wire.tipo='mensual'; $wire.monto='2000'; $wire.mes_desde=3; $wire.mes_hasta=12; $wire.dia_vencimiento='10'; await $wire.guardarConcepto();`);
await wire('cobros.curso', `await $wire.nuevoConcepto(); $wire.nombre='Carpeta'; $wire.tipo='unico'; $wire.monto='8.000'; $wire.vencimiento='${ayer}'; $wire.color='emerald'; await $wire.guardarConcepto();`);
await esperar(500);
const tarjetas = await page.$$eval('a[href*="/cobros/concepto/"]', (as) => [...new Set(as.map((a) => a.textContent.trim()).filter(Boolean))]);
check('se crearon los 2 conceptos', tarjetas.includes('Cooperadora') && tarjetas.includes('Carpeta'), tarjetas);
await page.screenshot({ path: OUT + '/cobros-1-conceptos.png', fullPage: true });

// 2. Grilla de la Cooperadora: clic en una celda abre el modal de pago con el saldo
const hrefCoope = await page.$eval('a[href*="/cobros/concepto/"]', (a) => a.href);
await page.goto(hrefCoope, { waitUntil: 'networkidle0' });
await page.evaluate(() => document.querySelector('tbody button[wire\\:click*="registrar-pago"]').click());
await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.registrar-pago')?.$wire.monto === '2000', { timeout: 8000 });
check('la celda propone el saldo de la cuota', true);
// Cambiamos a $5000: reparte Marzo, Abril y la mitad de Mayo
await wire('cobros.registrar-pago', `$wire.monto = '5000'; await $wire.repartir();`);
const reparto = await wire('cobros.registrar-pago', `return Object.values($wire.reparto);`);
check('reparte 5000 empezando por la cuota más vieja', JSON.stringify(reparto) === JSON.stringify(['2000', '2000', '1000']), reparto);
const input = await page.$('input[type=file][wire\\:model="comprobante"]');
await input.uploadFile(PDF);
await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.registrar-pago')?.$wire.comprobante, { timeout: 10000 });
await page.screenshot({ path: OUT + '/cobros-2-registrar-pago.png' });
await wire('cobros.registrar-pago', `await $wire.guardar();`);
await esperar(800);
const chips = await page.$$eval('tbody tr:first-child td:not(:first-child) button', (bs) => bs.map((b) => b.textContent.trim()));
check('la grilla muestra Marzo y Abril pagados y Mayo parcial', chips[0] === '✓' && chips[1] === '✓' && chips[2].includes('1.000'), chips);
await page.screenshot({ path: OUT + '/cobros-3-grilla.png', fullPage: true });

// 3. Carla exenta de la cooperadora
const carla = await page.$$eval('tbody tr', (trs) => trs.find((t) => t.textContent.includes('Castro'))?.getAttribute('wire:key')?.replace('fila-', ''));
await wire('cobros.concepto', `await $wire.abrirAjuste(${carla}); $wire.ajusteTipo='exento'; $wire.ajusteMotivo='Beca'; await $wire.guardarAjuste();`);
await esperar(500);
const filaCarla = await page.$$eval('tbody tr', (trs) => trs.find((t) => t.textContent.includes('Castro')).textContent);
check('Carla aparece exenta', filaCarla.includes('Exento'), filaCarla.slice(0, 80));

// 4. Gasto con boleta asociado a la Carpeta
await page.goto(`${BASE}/cursos/${CURSO}/cobros?tab=gastos`, { waitUntil: 'networkidle0' });
const carpetaId = await page.evaluate(() => {
    const c = Livewire.all().find((c) => c.name === 'cobros.curso');
    return null;
});
await wire('cobros.curso', `await $wire.nuevoGasto(); $wire.g_descripcion='Carpetas y folios'; $wire.g_monto='5000'; $wire.g_categoria='Librería';`);
const opcion = await page.$$eval('select[wire\\:model="g_concepto_id"] option', (os) => os.find((o) => o.textContent.includes('Carpeta')).value);
await wire('cobros.curso', `$wire.g_concepto_id='${opcion}';`);
const inputBoleta = await page.$('input[type=file][wire\\:model="g_comprobante"]');
await inputBoleta.uploadFile(JPG);
await page.waitForFunction(() => Livewire.all().find((c) => c.name === 'cobros.curso')?.$wire.g_comprobante, { timeout: 10000 });
await wire('cobros.curso', `await $wire.guardarGasto();`);
await esperar(800);
const textoGastos = await page.evaluate(() => document.querySelector('table')?.innerText || '');
check('el gasto figura con su boleta', textoGastos.includes('Carpetas y folios') && textoGastos.includes('Ver'), textoGastos.slice(0, 200));
await page.screenshot({ path: OUT + '/cobros-4-gastos.png', fullPage: true });
const boleta = await page.$eval('a[href*="/archivos/gasto/"]', (a) => a.href);
const resBoleta = await page.evaluate(async (u) => { const x = await fetch(u); return [x.status, x.headers.get('content-type')]; }, boleta);
check('la boleta se abre (JPG)', resBoleta[0] === 200 && resBoleta[1] === 'image/jpeg', resBoleta);

// 5. Morosos
await page.goto(`${BASE}/cursos/${CURSO}/cobros?tab=morosos`, { waitUntil: 'networkidle0' });
const morosos = await page.evaluate(() => document.querySelector('table')?.innerText || '');
check('los 3 deben la carpeta (vencida ayer)', ['Alvarez', 'Benitez', 'Castro'].every((n) => morosos.includes(n)), morosos.slice(0, 300));
await page.screenshot({ path: OUT + '/cobros-5-morosos.png', fullPage: true });
const excel = await page.$eval('a[href*="morosos.xlsx"]', (a) => a.href);
const resExcel = await page.evaluate(async (u) => { const x = await fetch(u); return [x.status, x.headers.get('content-type')]; }, excel);
check('descarga el Excel de morosos', resExcel[0] === 200 && resExcel[1].includes('spreadsheet'), resExcel);

// 6. Estado de cuenta de Ana con su comprobante
await page.goto(`${BASE}/cursos/${CURSO}/cobros?tab=pagos`, { waitUntil: 'networkidle0' });
const comp = await page.$eval('a[href*="/archivos/pago/"]', (a) => a.href);
const resComp = await page.evaluate(async (u) => { const x = await fetch(u); return [x.status, x.headers.get('content-type')]; }, comp);
check('el comprobante PDF se abre', resComp[0] === 200 && resComp[1] === 'application/pdf', resComp);
await page.screenshot({ path: OUT + '/cobros-6-pagos.png', fullPage: true });
const hrefAna = await page.$eval('a[href*="/cobros/alumno/"]', (a) => a.href);
await page.goto(hrefAna, { waitUntil: 'networkidle0' });
await page.screenshot({ path: OUT + '/cobros-7-alumno.png', fullPage: true });
await page.goto(`${BASE}/cobros`, { waitUntil: 'networkidle0' });
await page.screenshot({ path: OUT + '/cobros-8-index.png', fullPage: true });

check('sin errores de JS ni 500', errores.length === 0, errores);
console.log(JSON.stringify(r, null, 1));
await browser.close();
