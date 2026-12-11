// Prueba de humo del editor en un navegador real (Chrome instalado).
// Uso: node tests/e2e/editor.mjs [baseUrl] [carpetaCapturas]
//
// Los gestos se disparan como eventos DOM dentro de la página (no con el
// input de CDP, que en Chrome 159 + Puppeteer 26 llega de forma intermitente).
import puppeteer from 'puppeteer';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const OUT = process.argv[3] || '.';
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, defaultViewport: { width: 1600, height: 1000 } });
const page = await browser.newPage();
const errores = [];
page.on('pageerror', (e) => errores.push('pageerror: ' + e.message));
page.on('console', (m) => ['error', 'warn'].includes(m.type()) && errores.push(m.type() + ': ' + m.text().slice(0, 200)));
const esperar = (ms) => new Promise((r) => setTimeout(r, ms));
const resultados = {};
const check = (nombre, ok, detalle) => (resultados[nombre] = ok ? 'OK' : 'FALLA ' + JSON.stringify(detalle));

await page.goto(BASE + '/login');
await page.type('input[type=email]', 'mariana@irigoyen.test');
await page.type('input[type=password]', 'password');
await page.click('button[type=submit]');
await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });

await page.goto(BASE + '/cursos/1/disenos/varon/portada', { waitUntil: 'networkidle0' });
await page.waitForSelector('.ed-hoja .pe-el');
await esperar(500);

// Helpers dentro de la página
await page.evaluate(() => {
    window.ed = () => Alpine.$data(document.querySelector('[x-data]'));
    window.mouse = (tipo, x, y, destino) => {
        const opts = { bubbles: true, cancelable: true, clientX: x, clientY: y, button: 0, buttons: tipo === 'mouseup' ? 0 : 1, view: window };
        const el = destino || document.elementFromPoint(x, y);
        const p = tipo.replace('mouse', 'pointer');
        el.dispatchEvent(new PointerEvent(p, { ...opts, pointerId: 1, pointerType: 'mouse', isPrimary: true }));
        el.dispatchEvent(new MouseEvent(tipo, opts));
    };
    window.arrastrar = async (desde, dx, dy, pasos = 10, destino = null) => {
        const [x, y] = desde;
        const el = destino || document.elementFromPoint(x, y);
        mouse('mousedown', x, y, el);
        for (let i = 1; i <= pasos; i++) {
            await new Promise((r) => requestAnimationFrame(r));
            mouse('mousemove', x + (dx * i) / pasos, y + (dy * i) / pasos, window.document);
        }
        mouse('mouseup', x + dx, y + dy, window.document);
        await new Promise((r) => setTimeout(r, 100));
    };
    window.tecla = (key, extra = {}) => window.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...extra }));
});
await page.screenshot({ path: OUT + '/editor-1.png' });

// 1. Seleccionar con clic y arrastrar "MIS TRABAJITOS" 100 px → y 50 px ↓
const antes = await page.evaluate(() => {
    const t = ed().layout.elementos.find((e) => e.valor === 'MIS TRABAJITOS');
    const r = document.querySelector(`.ed-hoja .pe-el[data-id="${t.id}"]`).getBoundingClientRect();
    return { id: t.id, x: t.x, y: t.y, escala: ed().escala, cx: r.x + r.width / 2, cy: r.y + r.height / 2 };
});
await page.evaluate(({ cx, cy }) => mouse('mousedown', cx, cy), antes);
await page.evaluate(({ cx, cy }) => mouse('mouseup', cx, cy, document), antes);
const seleccionado = await page.evaluate(() => ed().seleccionadoId);
check('seleccionar con clic', seleccionado === antes.id, seleccionado);

// Sin imán, para medir la precisión del arrastre.
await page.evaluate(() => (ed().iman = false));
await page.evaluate(({ cx, cy }) => arrastrar([cx, cy], 100, 50), antes);
const despues = await page.evaluate((id) => { const t = ed().layout.elementos.find((e) => e.id === id); return { x: t.x, y: t.y }; }, antes.id);
const esperadoX = antes.x + 100 / antes.escala / (96 / 25.4);
const esperadoY = antes.y + 50 / antes.escala / (96 / 25.4);
check('arrastrar (±1 mm)', Math.abs(despues.x - esperadoX) <= 1 && Math.abs(despues.y - esperadoY) <= 1, { despues: [despues.x, despues.y], esperado: [esperadoX.toFixed(1), esperadoY.toFixed(1)] });

// 2. Cambiar tamaño desde la esquina inferior derecha
const caja = await page.evaluate(() => {
    const c = document.querySelector('.moveable-control.moveable-se').getBoundingClientRect();
    const x = c.x + c.width / 2, y = c.y + c.height / 2;
    return { x, y, ancho: ed().sel.ancho, alto: ed().sel.alto };
});
await page.evaluate(({ x, y }) => arrastrar([x, y], 40, 20, 10, document.querySelector('.moveable-control.moveable-se')), caja);
const tam = await page.evaluate(() => ({ ancho: ed().sel.ancho, alto: ed().sel.alto }));
check('cambiar tamaño', tam.ancho > caja.ancho + 5 && tam.alto > caja.alto + 2, { antes: caja, despues: tam });

// 3. Rotar con la manija
const rot = await page.evaluate(() => {
    const c = document.querySelector('.moveable-rotation-control').getBoundingClientRect();
    return { x: c.x + c.width / 2, y: c.y + c.height / 2 };
});
await page.evaluate(({ x, y }) => arrastrar([x, y], 120, 40), rot);
const rotacion = await page.evaluate(() => ed().sel.rotacion);
check('rotar', Math.abs(rotacion) > 5, rotacion);

// 4. Flechas del teclado mueven 1 mm (Shift: 5)
const x0 = await page.evaluate(() => ed().sel.x);
await page.evaluate(() => { tecla('ArrowRight'); tecla('ArrowRight', { shiftKey: true }); });
const x1 = await page.evaluate(() => ed().sel.x);
check('flechas', Math.abs(x1 - x0 - 6) < 0.01, [x0, x1]);

// 5. Agregar, deshacer (Ctrl+Z), rehacer (Ctrl+Y)
const n0 = await page.evaluate(() => ed().layout.elementos.length);
await page.evaluate(() => [...document.querySelectorAll('aside button')].find((b) => b.textContent.includes('Texto')).click());
const n1 = await page.evaluate(() => ed().layout.elementos.length);
await page.evaluate(() => tecla('z', { ctrlKey: true }));
const n2 = await page.evaluate(() => ed().layout.elementos.length);
await page.evaluate(() => tecla('y', { ctrlKey: true }));
const n3 = await page.evaluate(() => ed().layout.elementos.length);
check('agregar / deshacer / rehacer', n1 === n0 + 1 && n2 === n0 && n3 === n0 + 1, [n0, n1, n2, n3]);

// 6. Doble clic para escribir sobre la hoja
await page.evaluate(() => ed().seleccionar(ed().layout.elementos.at(-1).id));
await page.evaluate(() => {
    const id = ed().seleccionadoId;
    const linea = document.querySelector(`.ed-hoja .pe-el[data-id="${id}"] .pe-linea`);
    linea.dispatchEvent(new MouseEvent('dblclick', { bubbles: true }));
});
await esperar(50);
await page.evaluate(() => {
    const l = document.activeElement;
    l.textContent = 'Hola {anio}';
    // Sin foco de ventana (headless) blur() no dispara el evento: lo mandamos a mano.
    l.dispatchEvent(new FocusEvent('blur'));
});
const valor = await page.evaluate(() => ({ valor: ed().sel.valor, tipo: ed().sel.tipo, activo: document.activeElement.className }));
check('editar texto con doble clic', valor.valor === 'Hola {anio}', valor);

// 7. Cambiar estilo desde el panel
await page.evaluate(() => {
    const input = [...document.querySelectorAll('aside input[type=number]')].find((i) => i.getAttribute('x-model.number') === 'sel.estilo.tamano');
    input.value = 50;
    input.dispatchEvent(new Event('input', { bubbles: true }));
});
const tamano = await page.evaluate(() => ({ modelo: ed().sel.estilo.tamano, dom: document.querySelector(`.ed-hoja .pe-el[data-id="${ed().seleccionadoId}"] .pe-texto`).style.fontSize }));
check('panel de estilo', tamano.modelo === 50 && tamano.dom === '50pt', tamano);

// 8. Vista previa con un alumno real
const alumno = await page.$$eval('header select option', (o) => o[1].value);
await page.select('header select', alumno);
await page.waitForFunction(() => ed().datos.campos['{apellido}'] !== 'Apellido', { timeout: 5000 });
await esperar(300);
await page.screenshot({ path: OUT + '/editor-2.png' });
check('vista previa con alumno real', true);

// 9. Autoguardado y "Guardar diseño" (Ctrl+S)
await page.waitForFunction(() => ed().mensaje.startsWith('Borrador guardado'), { timeout: 8000 });
check('autoguardado', true);
await page.evaluate(() => tecla('s', { ctrlKey: true }));
await page.waitForFunction(() => ed().mensaje.startsWith('Diseño guardado'), { timeout: 8000 });
check('guardar diseño', true);

// 10. Vista previa exacta (mismo HTML que el PDF)
await page.evaluate(() => ed().abrirVistaPrevia());
await page.waitForFunction(() => ed().vistaPrevia.html.includes('renderDocumento'), { timeout: 8000 });
await esperar(1500);
await page.screenshot({ path: OUT + '/editor-3.png' });
check('vista previa exacta', true);

// 11. Recarga: el diseño guardado persiste
const guardado = await page.evaluate(() => JSON.stringify(ed().layout.elementos.map((e) => [e.id, e.x, e.y])));
await page.goto(BASE + '/cursos/1/disenos/varon/portada', { waitUntil: 'networkidle0' });
await page.waitForSelector('.ed-hoja .pe-el');
const recargado = await page.evaluate(() => JSON.stringify(Alpine.$data(document.querySelector('[x-data]')).layout.elementos.map((e) => [e.id, e.x, e.y])));
check('persistencia', guardado === recargado, { guardado, recargado });

// 12. Hoja grupal: grilla con los alumnos reales
await page.goto(BASE + '/cursos/1/disenos/mujer/grupal', { waitUntil: 'networkidle0' });
await page.waitForFunction(() => document.querySelectorAll('.ed-hoja .pe-celda').length > 0);
await esperar(800);
const celdas = await page.evaluate(() => document.querySelectorAll('.ed-hoja .pe-celda').length);
await page.screenshot({ path: OUT + '/editor-4.png' });
check('grilla grupal', celdas === 11, celdas);

check('sin errores de JS', errores.length === 0, errores);
console.log(JSON.stringify(resultados, null, 1));
await browser.close();
process.exit(Object.values(resultados).every((r) => r === 'OK') ? 0 : 1);
