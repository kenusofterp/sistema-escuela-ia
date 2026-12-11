// Prueba de humo: foto nueva con herramientas (zoom, mover, girar) y luego "Ajustar encuadre".
// Uso: node tests/e2e/ajuste-foto.mjs baseUrl email password cursoId [carpetaCapturas]
import puppeteer from 'puppeteer';
import fs from 'fs';
import path from 'path';

const [BASE, EMAIL, PASS, CURSO, OUT = '.'] = process.argv.slice(2);
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1400, height: 1000 } });
const page = await browser.newPage();
await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
const errores = [];
page.on('pageerror', (e) => errores.push('pageerror: ' + e.message));
page.on('console', (m) => m.type() === 'error' && errores.push(m.text().slice(0, 200)));
const r = {};
page.on('dialog', async (dl) => { errores.push('dialog: ' + dl.message()); await dl.dismiss(); });
page.on('response', (res) => res.status() >= 400 && errores.push(res.status() + ' ' + res.url().slice(0, 120)));
const check = (n, ok, d) => (r[n] = ok ? 'OK' : 'FALLA ' + JSON.stringify(d));
const esperar = (ms) => new Promise((x) => setTimeout(x, ms));
const clic = (sel) => page.evaluate((s) => document.querySelector(s).click(), sel);
const datos = () => page.evaluate(() => { const i = document.querySelector('[x-ref=imagen]'); return i && i.cropper ? i.cropper.getCanvasData() : null; });

await page.goto(BASE + '/login');
await page.type('input[type=email]', EMAIL);
await page.type('input[type=password]', PASS);
await page.click('button[type=submit]');
await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });
await page.goto(`${BASE}/cursos/${CURSO}`, { waitUntil: 'networkidle0' });
const abrir = async () => { await page.evaluate(() => document.querySelector('li[data-alumno] button[title]').click()); await esperar(900); };
await abrir();

const png = path.join(OUT, 'prueba-ajuste.png');
const b64 = await page.evaluate(() => { const c = document.createElement('canvas'); c.width = 2400; c.height = 1600; const x = c.getContext('2d'); x.fillStyle = '#4a90d9'; x.fillRect(0, 0, 2400, 1600); x.fillStyle = '#ffd34d'; x.beginPath(); x.arc(1200, 800, 500, 0, 7); x.fill(); x.fillStyle = '#c0392b'; x.fillRect(0, 0, 300, 1600); return c.toDataURL('image/png').split(',')[1]; });
fs.writeFileSync(png, Buffer.from(b64, 'base64'));
await (await page.$('input[type=file][accept="image/jpeg,image/png,image/webp"]')).uploadFile(png);
await page.waitForSelector('.cropper-container', { timeout: 8000 });
await esperar(500);
const natural = await page.evaluate(() => document.querySelector('[x-ref=imagen]').cropper.getImageData().naturalWidth);
check('achicada a 1600 en el navegador', natural === 1600, natural);
check('herramientas visibles', await page.$eval('[data-herramientas]', (d) => d.offsetParent !== null), null);

const a = await datos();
await clic('[data-zoom-mas]'); await esperar(200);
const b = await datos();
check('acercar agranda', b.width > a.width * 1.05, [a.width, b.width]);
await clic('[data-zoom-menos]'); await clic('[data-zoom-menos]'); await clic('[data-zoom-menos]'); await esperar(200);
const c = await datos();
check('alejar achica', c.width < a.width, [a.width, c.width]);
await clic('[data-mover-izq]'); await esperar(150);
const d = await datos();
check('mover a la izquierda', d.left < c.left, [c.left, d.left]);
await clic('[data-mover-der]'); await clic('[data-mover-der]'); await esperar(150);
check('mover a la derecha', (await datos()).left > d.left, null);
await page.screenshot({ path: OUT + '/ajuste-1.png' });

// autorización y guardar
await page.evaluate(() => document.querySelector('[data-modal="foto-alumno"] ui-checkbox, [data-flux-checkbox]').click());
await esperar(300);
await page.evaluate(() => [...document.querySelectorAll('button')].find((x) => x.textContent.includes('Guardar foto')).click());
await esperar(4000);
const src1 = await page.$eval('li[data-alumno] img', (i) => i.src).catch(() => null);
check('foto guardada', !!src1, src1);

// Reabrir y "Ajustar encuadre"
await abrir();
const hayAjustar = await page.$('[data-ajustar]');
check('botón Ajustar encuadre', !!hayAjustar, null);
await clic('[data-ajustar]');
await page.waitForSelector('.cropper-container', { timeout: 8000 }).catch(() => { console.log(JSON.stringify({ r, errores }, null, 1)); process.exit(1); });
await esperar(600);
const estado = await page.evaluate(() => ({ data: document.querySelector('[x-ref=imagen]').cropper.getData(true), aviso: document.body.innerText.includes('No hace falta volver a marcar') }));
check('arranca del encuadre guardado', estado.data.width < 1600 && estado.aviso, estado);
await clic('[data-zoom-mas]'); await clic('[data-zoom-mas]'); await esperar(200);
await page.screenshot({ path: OUT + '/ajuste-2.png' });
await page.evaluate(() => [...document.querySelectorAll('button')].find((x) => x.textContent.includes('Guardar foto')).click());
await esperar(4000);
const src2 = await page.$eval('li[data-alumno] img', (i) => i.src).catch(() => null);
check('reencuadre guardado sin autorizar de nuevo', !!src2 && src2 !== src1, [src1, src2]);
await page.screenshot({ path: OUT + '/ajuste-3.png' });
check('sin errores de JS', errores.length === 0, errores);
console.log(JSON.stringify(r, null, 1));
await browser.close();
