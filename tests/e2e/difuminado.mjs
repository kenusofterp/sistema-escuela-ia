// Prueba de humo: difuminar el borde de una imagen y del fondo en el editor.
// Uso: node tests/e2e/difuminado.mjs baseUrl email password cursoId [carpetaCapturas]
import puppeteer from 'puppeteer';

const [BASE, EMAIL, PASS, CURSO, OUT = '.'] = process.argv.slice(2);
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1600, height: 1000 } });
const page = await browser.newPage();
await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
const errores = [];
page.on('pageerror', (e) => errores.push('pageerror: ' + e.message));
const r = {};
const check = (n, ok, d) => (r[n] = ok ? 'OK' : 'FALLA ' + JSON.stringify(d));
const esperar = (ms) => new Promise((x) => setTimeout(x, ms));

await page.goto(BASE + '/login');
await page.type('input[type=email]', EMAIL);
await page.type('input[type=password]', PASS);
await page.click('button[type=submit]');
await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });
await page.goto(`${BASE}/cursos/${CURSO}/disenos/mujer/portada`, { waitUntil: 'networkidle0' });
await page.waitForSelector('.ed-hoja .pe-el');
await esperar(600);

const info = await page.evaluate(async () => {
    const ed = Alpine.$data(document.querySelector('[x-data]'));
    const img = ed.layout.elementos.find((e) => e.tipo === 'imagen');
    if (!img) return { sinImagen: true, tipos: ed.layout.elementos.map((e) => e.tipo) };
    ed.seleccionar ? ed.seleccionar(img.id) : (ed.seleccion = img.id);
    await new Promise((x) => setTimeout(x, 300));
    img.difuminado = { lado: 'derecha', cantidad: 40 };
    ed.layout.hoja.fondo.difuminado = { lado: 'izquierda', cantidad: 35 };
    ed.cambio && ed.cambio();
    ed.cambioFondo && ed.cambioFondo();
    await new Promise((x) => setTimeout(x, 600));
    const nodo = document.querySelector(`.ed-hoja [data-id="${img.id}"] img`) || document.querySelector('.ed-hoja .pe-el img');
    const fondo = document.querySelector('.ed-hoja .pe-fondo img, .ed-hoja .pe-fondo');
    const m = (n) => n && (n.style.maskImage || n.style.webkitMaskImage || getComputedStyle(n).maskImage);
    return { img: m(nodo), fondo: m(fondo), tieneFondo: !!ed.layout.hoja.fondo.imagen_id };
});
check('máscara en la imagen', info.img && info.img.includes('linear-gradient'), info);
check('máscara en el fondo (si tiene imagen)', !info.tieneFondo || (info.fondo && info.fondo.includes('linear-gradient')), info);
await page.screenshot({ path: OUT + '/difuminado.png' });
check('sin errores de JS', errores.length === 0, errores);
console.log(JSON.stringify(r, null, 1));
await browser.close();
