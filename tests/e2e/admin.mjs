// Prueba de humo del panel del administrador: escuela → maestra → curso → segunda escuela → asignación.
// Requiere la base vacía con el superadmin. Uso: node tests/e2e/admin.mjs baseUrl adminEmail adminClave [capturas]
import puppeteer from 'puppeteer';

const [BASE, AEMAIL, ACLAVE, OUT = '.'] = process.argv.slice(2);
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1400, height: 950 } });
const errores = [];
const r = {};
const check = (n, ok, d) => (r[n] = ok ? 'OK' : 'FALLA ' + JSON.stringify(d));
const esperar = (ms) => new Promise((x) => setTimeout(x, ms));

async function sesion() {
    const ctx = await browser.createBrowserContext();
    const page = await ctx.newPage();
    await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
    await page.evaluateOnNewDocument(() => { try { localStorage.setItem('flux.appearance', 'light'); } catch {} });
    page.on('pageerror', (e) => errores.push(e.message));
    page.on('dialog', (d) => d.accept());
    return page;
}
async function helpers(page) {
    await page.evaluate(() => {
        window.campo = (et, raiz = document) => {
            const l = [...raiz.querySelectorAll('ui-label, label')].find((x) => x.textContent.trim().replace(/\s+/g, ' ').startsWith(et));
            if (!l) throw new Error('campo ' + et);
            return l.closest('ui-field, [data-flux-field]').querySelector('input:not([type=hidden]), select, textarea');
        };
        window.llenar = (et, v, raiz) => { const c = campo(et, raiz); c.value = v; c.dispatchEvent(new Event('input', { bubbles: true })); c.dispatchEvent(new Event('change', { bubbles: true })); };
        window.elegir = (et, texto, raiz) => { const c = campo(et, raiz); const o = [...c.options].find((x) => x.textContent.includes(texto)); if (!o) throw new Error('opción ' + texto); llenar(et, o.value, raiz); };
        window.boton = (t, raiz = document) => { const b = [...raiz.querySelectorAll('button, a')].filter((b) => b.offsetParent !== null || b.closest('dialog[open]')).find((x) => x.innerText.trim().includes(t)); if (!b) throw new Error('botón ' + t); b.click(); };
        window.modal = () => document.querySelector('dialog[open]') || document;
    });
}
async function ir(page, ruta) { await page.goto(BASE + ruta, { waitUntil: 'networkidle0' }); await helpers(page); }
async function listo(page, ms = 500) { await page.waitForNetworkIdle({ idleTime: 300, timeout: 30000 }).catch(() => {}); await esperar(ms); await helpers(page); }
async function login(page, email, clave) {
    await ir(page, '/login');
    await page.type('input[type=email]', email);
    await page.type('input[type=password]', clave);
    await page.click('button[type=submit]');
    await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });
    await listo(page);
}
async function crearEscuela(page, nombre) {
    await ir(page, '/admin/escuelas');
    await page.evaluate((n) => { llenar('Nombre completo', n); }, nombre);
    await esperar(200);
    await page.evaluate(() => boton('Agregar escuela'));
    await page.waitForFunction(() => /\/admin\/escuelas\/\d+/.test(location.pathname), { timeout: 10000 });
    await listo(page);
    return page.evaluate(() => location.pathname);
}
async function nuevoCurso(page, division, maestra) {
    await page.evaluate(() => document.querySelector('[data-pestana=cursos]').click());
    await listo(page);
    await page.evaluate(() => boton('Nuevo curso'));
    await listo(page);
    await page.evaluate((d, m) => { llenar('División', d, modal()); if (m) elegir('Maestra a cargo', m, modal()); }, division, maestra);
    await esperar(200);
    await page.evaluate(() => boton('Guardar', modal()));
    await listo(page, 800);
}

const admin = await sesion();
await login(admin, AEMAIL, ACLAVE);

// 1) Escuela + maestra
const rutaUno = await crearEscuela(admin, 'Escuela Uno');
check('crear escuela lleva a su ficha', /\/admin\/escuelas\/\d+/.test(rutaUno), rutaUno);
await admin.evaluate(() => { const f = document.querySelector('[data-form=crear-cuenta]'); llenar('Nombre y apellido', 'Mariana López', f); llenar('Se imprime como', 'Seño Mariana', f); llenar('Email', 'mariana@prueba.test', f); });
await esperar(200);
await admin.evaluate(() => boton('Crear cuenta', document.querySelector('[data-form=crear-cuenta]')));
await listo(admin, 800);
const datos = await admin.$eval('[data-clave-generada] code', (c) => c.innerText).catch(() => null);
const clave = datos && (datos.match(/Contraseña: (\w+)/) || [])[1];
check('cuenta creada con contraseña generada', !!clave, datos);
await admin.screenshot({ path: OUT + '/admin-1-equipo.png' });

// 2) Curso con la maestra
await nuevoCurso(admin, 'A', 'Mariana López');
const filaA = await admin.evaluate(() => { const s = document.querySelector('[data-asignar]'); return s && s.options[s.selectedIndex].textContent; });
check('curso creado con la maestra', filaA && filaA.includes('Mariana'), filaA);
await admin.screenshot({ path: OUT + '/admin-2-cursos.png' });

// 3) Segunda escuela con un curso sin maestra
await crearEscuela(admin, 'Escuela Dos');
await nuevoCurso(admin, 'B', null);

// 4) Ficha de la maestra: sumarla a la escuela Dos y asignarle el curso de ahí
await ir(admin, '/admin/usuarios');
await admin.evaluate(() => [...document.querySelectorAll('a')].find((a) => a.textContent.includes('Mariana López')).click());
await admin.waitForFunction(() => /\/admin\/usuarios\/\d+/.test(location.pathname), { timeout: 10000 });
await listo(admin);
await admin.evaluate(() => { const f = document.querySelector('[data-form=sumar-escuela]'); elegir('Sumar a otra escuela', 'Escuela Dos', f); });
await esperar(200);
await admin.evaluate(() => boton('Sumar', document.querySelector('[data-form=sumar-escuela]')));
await listo(admin, 800);
const nEscuelas = await admin.$$eval('[data-escuela]', (x) => x.length);
check('sumada a la segunda escuela', nEscuelas === 2, nEscuelas);
await admin.evaluate(() => { const f = document.querySelector('[data-form=asignar-curso]'); elegir('Asignarle un curso', 'B', f); });
await esperar(200);
await admin.evaluate(() => boton('Asignar', document.querySelector('[data-form=asignar-curso]')));
await listo(admin, 800);
const cursosFicha = await admin.evaluate(() => document.body.innerText.match(/\d° [AB] — /g) || []);
check('dos cursos a cargo (una por escuela)', cursosFicha.length >= 2, cursosFicha);
await admin.screenshot({ path: OUT + '/admin-3-ficha.png', fullPage: true });

// 5) La maestra entra con la contraseña generada
const maestra = await sesion();
await login(maestra, 'mariana@prueba.test', clave || 'x');
const enCursos = await maestra.evaluate(() => location.pathname + ' | ' + document.body.innerText.slice(0, 600));
check('la maestra entra y ve su curso', enCursos.includes('/cursos') && /1° A|\d° A/.test(enCursos), enCursos.slice(0, 200));
const selector = await maestra.evaluate(() => document.body.innerText.includes('Escuela Dos'));
check('puede cambiar a la otra escuela', selector, null);
await maestra.screenshot({ path: OUT + '/admin-4-maestra.png' });

check('sin errores de JS', errores.length === 0, errores);
console.log(JSON.stringify(r, null, 1));
await browser.close();
