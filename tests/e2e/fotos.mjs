// Prueba de humo: subir una foto con recorte 4:5 desde la pantalla del curso.
// Uso: node tests/e2e/fotos.mjs [baseUrl] [carpetaCapturas]
import puppeteer from 'puppeteer';
import fs from 'fs';
import path from 'path';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const OUT = process.argv[3] || '.';
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1400, height: 1000 } });
const page = await browser.newPage();
const errores = [];
page.on('pageerror', (e) => errores.push('pageerror: ' + e.message));
page.on('console', (m) => m.type() === 'error' && errores.push(m.text().slice(0, 200)));
const resultados = {};
const check = (n, ok, d) => (resultados[n] = ok ? 'OK' : 'FALLA ' + JSON.stringify(d));
const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

await page.goto(BASE + '/login');
await page.type('input[type=email]', 'mariana@irigoyen.test');
await page.type('input[type=password]', 'password');
await page.click('button[type=submit]');
await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });
await page.goto(BASE + '/cursos/1', { waitUntil: 'networkidle0' });

// Ordenable: Sortable quedó enganchado en las dos listas
await esperar(500);
const listas = await page.$$eval('ul[x-ordenable]', (uls) => uls.map((u) => Object.keys(u).some((k) => k.startsWith('Sortable'))));
check('listas ordenables', listas.length === 2 && listas.every(Boolean), listas);

// Abrir el modal de foto del primer alumno
const alumnoId = await page.$eval('li[data-alumno]', (li) => li.dataset.alumno);
await page.evaluate(() => document.querySelector('li[data-alumno] button[title]').click());
await page.waitForSelector('[data-modal="foto-alumno"] input[type=file]:not([capture])', { visible: false, timeout: 5000 }).catch(() => {});
await esperar(800);

// Foto de prueba (rectangular, 1200×800) para ver el recorte
const png = path.join(OUT, 'prueba-foto.png');
const b64 = await page.evaluate(() => { const c = document.createElement('canvas'); c.width = 1200; c.height = 800; const x = c.getContext('2d'); x.fillStyle = '#4a90d9'; x.fillRect(0, 0, 1200, 800); x.fillStyle = '#ffd34d'; x.beginPath(); x.arc(600, 400, 250, 0, 7); x.fill(); return c.toDataURL('image/png').split(',')[1]; });
fs.writeFileSync(png, Buffer.from(b64, 'base64'));
const input = await page.$('input[type=file][accept="image/jpeg,image/png,image/webp"]');
await input.uploadFile(png);
await page.waitForSelector('.cropper-container', { timeout: 8000 }).catch(() => {});
const proporcion = await page.evaluate(() => { const c = document.querySelector('.cropper-crop-box'); return c ? c.offsetWidth / c.offsetHeight : null; });
check('recorte 4:5', proporcion && Math.abs(proporcion - 0.8) < 0.02, proporcion);
await page.screenshot({ path: OUT + '/fotos-1.png' });

// Guardar sin autorización → mensaje
const guardar = async () => page.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.textContent.includes('Guardar foto')).click());
await guardar();
await esperar(2500);
const aviso = await page.evaluate(() => document.body.innerText.includes('confirmar que la familia la autorizó'));
check('exige autorización', aviso, aviso);

// Marcar autorización y guardar
await page.evaluate(() => { const cb = [...document.querySelectorAll('[data-modal="foto-alumno"] ui-checkbox, [data-flux-checkbox]')][0]; cb && cb.click(); });
await esperar(300);
await guardar();
await esperar(3000);
const conFoto = await page.$eval(`li[data-alumno="${alumnoId}"] img`, (i) => i.src).catch(() => null);
check('foto guardada y visible', !!conFoto && conFoto.includes('/archivos/foto/'), conFoto);
await page.screenshot({ path: OUT + '/fotos-2.png' });

check('sin errores de JS', errores.length === 0, errores);
console.log(JSON.stringify(resultados, null, 1));
await browser.close();
