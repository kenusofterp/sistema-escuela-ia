/*
 * Editor visual de portadas (Alpine + Moveable).
 *
 * El lienzo se dibuja con el MISMO renderizador que el PDF (window.Portadas,
 * resources/js/portadas/render.js), en modo editor. Las posiciones se guardan
 * en mm; durante el arrastre Moveable trabaja en px y al soltar se convierte.
 */
import Alpine from 'alpinejs';
import Moveable from 'moveable';
import '../portadas/render.js';
import '../../css/hoja.css';

const PX_POR_MM = 96 / 25.4;
const HOJA = { ancho: 297, alto: 210 };
const LIMITE_HISTORIAL = 60;

const aMm = (px) => Math.round((px / PX_POR_MM) * 10) / 10;
const clonar = (o) => JSON.parse(JSON.stringify(o));
const nuevoId = () => 'e' + Math.random().toString(36).slice(2, 9);

function rotacionDe(nodo) {
    const m = /rotate\((-?[\d.]+)deg\)/.exec(nodo.style.transform || '');
    return m ? Math.round(parseFloat(m[1]) * 10) / 10 : 0;
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]').content;
}

async function pedir(url, metodo = 'GET', cuerpo = null, comoTexto = false) {
    const opciones = {
        method: metodo,
        headers: { Accept: comoTexto ? 'text/html' : 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    };
    if (cuerpo instanceof FormData) {
        opciones.body = cuerpo;
    } else if (cuerpo) {
        opciones.headers['Content-Type'] = 'application/json';
        opciones.body = JSON.stringify(cuerpo);
    }
    const r = await fetch(url, opciones);
    if (!r.ok) {
        let mensaje = 'Error ' + r.status;
        try {
            const j = await r.json();
            mensaje = j.errors ? Object.values(j.errors).flat().join(' ') : j.message || mensaje;
        } catch (e) {}
        throw new Error(mensaje);
    }
    return comoTexto ? r.text() : r.json();
}

/* Valores por defecto de cada elemento nuevo (centrado en la hoja). */
function crearElemento(tipo, extra = {}) {
    const base = { id: nuevoId(), tipo, rotacion: 0, z: 10 };
    const centro = (ancho, alto) => ({ x: (HOJA.ancho - ancho) / 2, y: (HOJA.alto - alto) / 2, ancho, alto });
    switch (tipo) {
        case 'texto':
            return { ...base, ...centro(120, 20), valor: 'Texto', estilo: { fuente: 'Fredoka', tamano: 28, color: '#222222', alinear: 'center' }, ...extra };
        case 'campo':
            return {
                ...base,
                ...centro(140, 20),
                valor: '{apellido_nombre}',
                estilo: { fuente: 'Fredoka', tamano: 28, color: '#222222', alinear: 'center', negrita: true, ajustar_ancho: true },
                ...extra,
            };
        case 'logo':
            return { ...base, ...centro(40, 40), ...extra };
        case 'imagen':
            return { ...base, ...centro(80, 80), ajuste: 'contain', ...extra };
        case 'foto_alumno':
            return { ...base, ...centro(48, 60), forma: 'ovalo', marco: { color: '#333333', ancho: 0.6 }, ...extra };
        case 'forma':
            return { ...base, ...centro(80, 50), z: 2, forma: 'redondeado', relleno: '#ffffff', marco: { color: '#333333', ancho: 0.6 }, ...extra };
        case 'grilla':
            return {
                ...base,
                x: 10,
                y: 40,
                ancho: 277,
                alto: 150,
                z: 5,
                grilla: {
                    columnas: 'auto',
                    forma: 'ovalo',
                    separacion: 3,
                    marco: { color: '#333333', ancho: 0.5 },
                    nombre: { fuente: 'Fredoka', tamano: 12, negrita: true, color: '#333333', alinear: 'center' },
                },
                ...extra,
            };
    }
}

/* Estructuras opcionales que el panel edita con x-model: se crean si faltan. */
function completar(el) {
    if (el.tipo === 'texto' || el.tipo === 'campo') {
        el.estilo = el.estilo || {};
        el.estilo.contorno = el.estilo.contorno || { color: '#ffffff', ancho: 0 };
    }
    if (el.tipo === 'imagen') {
        el.difuminado = el.difuminado || { lado: '', cantidad: 30 };
    }
    if (['foto_alumno', 'forma'].includes(el.tipo)) {
        el.marco = el.marco || { color: '#333333', ancho: 0 };
    }
    if (el.tipo === 'grilla') {
        el.grilla = el.grilla || {};
        el.grilla.marco = el.grilla.marco || { color: '#333333', ancho: 0 };
        el.grilla.nombre = el.grilla.nombre || { fuente: 'Fredoka', tamano: 12, color: '#333333' };
    }
    return el;
}

function editorPortada(cfg) {
    // Objetos no reactivos (Alpine no debe envolverlos en Proxy).
    let mov = null;
    let hoja = null;
    let timerAutoguardado = null;
    let timerHistorial = null;

    return {
        cfg,
        layout: null,
        seleccionadoId: null,
        historial: [],
        indice: -1,
        escala: 1,
        zoomManual: null,
        estado: 'guardado', // guardado | pendiente | guardando | error
        mensaje: '',
        ultimoGuardadoActivo: '',
        alumnoId: '',
        verAlumnosReales: true,
        mostrarRecuperar: false,
        biblioteca: { abierta: false, modo: 'insertar', lista: [], filtro: 'todas', cargando: false, subiendo: false, error: '', tipo: 'dibujo', derechos: false, compartida: false },
        vistaPrevia: { abierta: false, html: '', cargando: false },
        editandoTexto: false,
        iman: true,
        datos: clonar(cfg.datos),

        init() {
            this.layout = clonar(this.cfg.layout);
            this.layout.hoja = this.layout.hoja || {};
            this.layout.hoja.fondo = this.layout.hoja.fondo || { color: '#ffffff' };
            this.layout.hoja.fondo.difuminado = this.layout.hoja.fondo.difuminado || { lado: '', cantidad: 30 };
            this.layout.elementos.forEach(completar);
            this.ultimoGuardadoActivo = JSON.stringify(this.layout);
            this.mostrarRecuperar = !!(this.cfg.borrador && JSON.stringify(this.cfg.borrador.layout) !== JSON.stringify(this.cfg.layout));
            this.pushHistorial();

            hoja = this.$refs.hoja;
            this.crearMoveable();
            this.$watch('iman', (v) => (mov.snappable = v));
            this.render();
            window.Portadas.fuentesListas().then(() => this.render());

            this.ajustarEscala();
            new ResizeObserver(() => this.ajustarEscala()).observe(this.$refs.escenario);
            window.addEventListener('keydown', (e) => this.teclado(e));
            window.addEventListener('beforeunload', (e) => {
                if (this.estado === 'pendiente' || this.estado === 'guardando') {
                    this.autoguardar();
                    e.preventDefault();
                }
            });

            if (this.cfg.variante === 'grupal') this.cargarGrupo();
        },

        /* ---------- selección y render ---------- */

        get sel() {
            return this.layout.elementos.find((e) => e.id === this.seleccionadoId) || null;
        },

        get sinGuardar() {
            return JSON.stringify(this.layout) !== this.ultimoGuardadoActivo;
        },

        get tieneGrilla() {
            return this.layout.elementos.some((e) => e.tipo === 'grilla');
        },

        datosRender() {
            const d = clonar(this.datos);
            if (this.cfg.variante === 'grupal' && !this.verAlumnosReales) d.alumnos = [];
            return d;
        },

        render() {
            window.Portadas.renderHoja(hoja, this.layout, this.datosRender(), { editor: true });
            window.Portadas.ajustarTextos(hoja);
            this.marcarSeleccion();
        },

        renderSeleccionado() {
            const el = this.sel;
            if (!el) return this.render();
            if (el.tipo === 'fondo') return this.render();
            window.Portadas.renderElemento(hoja, el, this.datosRender(), { editor: true });
            this.marcarSeleccion();
        },

        nodo(id) {
            return hoja.querySelector(`:scope > .pe-el[data-id="${id}"]`);
        },

        marcarSeleccion() {
            hoja.querySelectorAll(':scope > .pe-el').forEach((n) => {
                n.classList.toggle('ed-seleccionado', n.dataset.id === this.seleccionadoId);
                const el = this.layout.elementos.find((e) => e.id === n.dataset.id);
                n.classList.toggle('ed-bloqueado', !!(el && el.bloqueado));
            });
            const n = this.seleccionadoId ? this.nodo(this.seleccionadoId) : null;
            const bloqueado = this.sel && this.sel.bloqueado;
            mov.target = n && !bloqueado ? n : null;
            mov.elementGuidelines = [hoja, ...hoja.querySelectorAll(':scope > .pe-el:not(.ed-seleccionado)')];
            mov.updateRect();
        },

        seleccionar(id) {
            if (this.editandoTexto) return;
            this.seleccionadoId = id;
            this.marcarSeleccion();
        },

        clicHoja(e) {
            const n = e.target.closest('.pe-el');
            this.seleccionar(n ? n.dataset.id : null);
        },

        /* ---------- Moveable: arrastrar, cambiar tamaño, rotar ---------- */

        crearMoveable() {
            mov = new Moveable(this.$refs.escenario, {
                target: null,
                draggable: true,
                resizable: true,
                rotatable: true,
                snappable: true,
                snapThreshold: 6,
                isDisplaySnapDigit: true,
                snapDirections: { top: true, left: true, bottom: true, right: true, center: true, middle: true },
                elementSnapDirections: { top: true, left: true, bottom: true, right: true, center: true, middle: true },
                renderDirections: ['nw', 'n', 'ne', 'w', 'e', 'sw', 's', 'se'],
                keepRatio: false,
                origin: false,
                throttleRotate: 1,
                rotationPosition: 'top',
            });

            mov.on('drag', (e) => {
                e.target.style.left = `${e.left}px`;
                e.target.style.top = `${e.top}px`;
            });
            mov.on('dragEnd', (e) => e.isDrag && this.leerCaja(e.target));

            // Moveable interpreta mal las medidas en mm del estilo: le damos el tamaño real en px.
            mov.on('resizeStart', (e) => {
                const n = e.target;
                e.setMin([4, 4]);
                e.set([n.offsetWidth, n.offsetHeight]);
                e.dragStart && e.dragStart.set([n.offsetLeft, n.offsetTop]);
            });
            mov.on('resize', (e) => {
                e.target.style.width = `${e.width}px`;
                e.target.style.height = `${e.height}px`;
                e.target.style.left = `${e.drag.left}px`;
                e.target.style.top = `${e.drag.top}px`;
            });
            mov.on('resizeEnd', (e) => e.isDrag && this.leerCaja(e.target));

            mov.on('rotate', (e) => {
                e.target.style.transform = `rotate(${e.rotation}deg)`;
            });
            mov.on('rotateEnd', (e) => e.isDrag && this.leerCaja(e.target));
        },

        /** Pasa la caja del nodo (px, ya movido por Moveable) al layout en mm. */
        leerCaja(nodo) {
            const el = this.layout.elementos.find((x) => x.id === nodo.dataset.id);
            // Un mismo gesto puede cerrar dos veces (pointerup + mouseup): la segunda
            // llega con el nodo viejo, ya reemplazado por el re-render.
            if (!el || !nodo.isConnected) return;
            const cs = getComputedStyle(nodo);
            const caja = [cs.left, cs.top, cs.width, cs.height].map(parseFloat);
            if (caja.some((v) => !Number.isFinite(v))) return;
            el.x = aMm(caja[0]);
            el.y = aMm(caja[1]);
            el.ancho = Math.max(1, aMm(caja[2]));
            el.alto = Math.max(1, aMm(caja[3]));
            el.rotacion = rotacionDe(nodo);
            this.renderSeleccionado();
            this.registrarCambio(true);
        },

        /* ---------- escala del lienzo ---------- */

        ajustarEscala() {
            const esc = this.$refs.escenario;
            const auto = Math.min((esc.clientWidth - 48) / (HOJA.ancho * PX_POR_MM), (esc.clientHeight - 48) / (HOJA.alto * PX_POR_MM));
            this.escala = Math.max(0.2, this.zoomManual || auto);
            this.$nextTick(() => mov && mov.updateRect());
        },

        zoom(delta) {
            this.zoomManual = delta === 0 ? null : Math.min(3, Math.max(0.25, (this.zoomManual || this.escala) + delta));
            this.ajustarEscala();
        },

        /* ---------- cambios, historial y guardado ---------- */

        /** Llamado desde el panel de propiedades (x-model ya cambió el layout). */
        cambio() {
            this.renderSeleccionado();
            this.registrarCambio(false);
        },

        cambioFondo() {
            this.render();
            this.registrarCambio(false);
        },

        registrarCambio(inmediato) {
            clearTimeout(timerHistorial);
            if (inmediato) this.pushHistorial();
            else timerHistorial = setTimeout(() => this.pushHistorial(), 400);
            this.programarAutoguardado();
        },

        pushHistorial() {
            const estado = JSON.stringify(this.layout);
            if (this.historial[this.indice] === estado) return;
            this.historial = this.historial.slice(0, this.indice + 1);
            this.historial.push(estado);
            if (this.historial.length > LIMITE_HISTORIAL) this.historial.shift();
            this.indice = this.historial.length - 1;
        },

        get puedeDeshacer() {
            return this.indice > 0;
        },
        get puedeRehacer() {
            return this.indice < this.historial.length - 1;
        },

        deshacer() {
            clearTimeout(timerHistorial);
            this.pushHistorial();
            if (!this.puedeDeshacer) return;
            this.indice--;
            this.restaurar();
        },

        rehacer() {
            if (!this.puedeRehacer) return;
            this.indice++;
            this.restaurar();
        },

        restaurar() {
            this.layout = JSON.parse(this.historial[this.indice]);
            if (!this.sel) this.seleccionadoId = null;
            this.render();
            this.programarAutoguardado();
        },

        programarAutoguardado() {
            this.estado = 'pendiente';
            clearTimeout(timerAutoguardado);
            timerAutoguardado = setTimeout(() => this.autoguardar(), 3000);
        },

        async autoguardar() {
            clearTimeout(timerAutoguardado);
            if (this.estado !== 'pendiente') return;
            this.estado = 'guardando';
            try {
                const r = await pedir(this.cfg.urls.borrador, 'PUT', { variante: this.cfg.variante, layout: this.layout });
                this.estado = 'guardado';
                this.mensaje = 'Borrador guardado ' + r.guardado_at;
            } catch (e) {
                this.estado = 'error';
                this.mensaje = e.message;
            }
        },

        async guardarDiseno() {
            clearTimeout(timerAutoguardado);
            this.estado = 'guardando';
            try {
                const r = await pedir(this.cfg.urls.guardar, 'POST', { variante: this.cfg.variante, layout: this.layout });
                this.cfg.version = r.version;
                this.ultimoGuardadoActivo = JSON.stringify(this.layout);
                this.estado = 'guardado';
                this.mensaje = 'Diseño guardado (versión ' + r.version + ')';
                this.mostrarRecuperar = false;
            } catch (e) {
                this.estado = 'error';
                this.mensaje = e.message;
            }
        },

        recuperarBorrador() {
            this.layout = clonar(this.cfg.borrador.layout);
            this.layout.elementos.forEach(completar);
            this.mostrarRecuperar = false;
            this.seleccionadoId = null;
            this.render();
            this.pushHistorial();
        },

        /* ---------- agregar, duplicar, borrar, capas ---------- */

        agregar(tipo, extra = {}) {
            const el = completar(crearElemento(tipo, extra));
            el.z = this.zMax() + 1;
            this.layout.elementos.push(el);
            this.render();
            this.seleccionar(el.id);
            this.registrarCambio(true);
        },

        agregarCampo(campo) {
            if (campo) this.agregar('campo', { valor: campo });
        },

        duplicar() {
            if (!this.sel) return;
            const copia = clonar(this.sel);
            copia.id = nuevoId();
            copia.x += 5;
            copia.y += 5;
            copia.z = this.zMax() + 1;
            delete copia.bloqueado;
            this.layout.elementos.push(copia);
            this.render();
            this.seleccionar(copia.id);
            this.registrarCambio(true);
        },

        borrar() {
            if (!this.sel) return;
            this.layout.elementos = this.layout.elementos.filter((e) => e.id !== this.seleccionadoId);
            this.seleccionadoId = null;
            this.render();
            this.registrarCambio(true);
        },

        zMax() {
            return this.layout.elementos.reduce((m, e) => Math.max(m, e.z || 0), 0);
        },

        capa(direccion) {
            if (!this.sel) return;
            const orden = [...this.layout.elementos].sort((a, b) => (a.z || 0) - (b.z || 0));
            const i = orden.findIndex((e) => e.id === this.seleccionadoId);
            orden.splice(i, 1);
            const destino = { frente: orden.length, adelante: Math.min(orden.length, i + 1), atras: Math.max(0, i - 1), fondo: 0 }[direccion];
            orden.splice(destino, 0, this.sel);
            orden.forEach((e, k) => (e.z = k + 1));
            this.render();
            this.registrarCambio(true);
        },

        alternarBloqueo() {
            if (!this.sel) return;
            this.sel.bloqueado = !this.sel.bloqueado;
            if (!this.sel.bloqueado) delete this.sel.bloqueado;
            this.marcarSeleccion();
            this.registrarCambio(true);
        },

        alinear(como) {
            const el = this.sel;
            if (!el) return;
            const pos = {
                izquierda: () => (el.x = 0),
                centro: () => (el.x = Math.round(((HOJA.ancho - el.ancho) / 2) * 10) / 10),
                derecha: () => (el.x = Math.round((HOJA.ancho - el.ancho) * 10) / 10),
                arriba: () => (el.y = 0),
                medio: () => (el.y = Math.round(((HOJA.alto - el.alto) / 2) * 10) / 10),
                abajo: () => (el.y = Math.round((HOJA.alto - el.alto) * 10) / 10),
            };
            pos[como]();
            this.renderSeleccionado();
            this.registrarCambio(true);
        },

        mover(dx, dy) {
            const el = this.sel;
            if (!el || el.bloqueado) return;
            el.x = Math.round((el.x + dx) * 10) / 10;
            el.y = Math.round((el.y + dy) * 10) / 10;
            this.renderSeleccionado();
            this.registrarCambio(false);
        },

        /* ---------- edición de texto sobre la hoja (doble clic) ---------- */

        dobleClic(e) {
            const n = e.target.closest('.pe-el');
            if (!n) return;
            const el = this.layout.elementos.find((x) => x.id === n.dataset.id);
            if (!el || el.tipo !== 'texto' || el.bloqueado) return;
            const linea = n.querySelector('.pe-linea');
            this.editandoTexto = true;
            mov.target = null;
            linea.textContent = el.valor; // el valor crudo, con sus {campos}
            linea.contentEditable = 'plaintext-only';
            linea.focus();
            document.getSelection().selectAllChildren(linea);
            const terminar = () => {
                linea.removeEventListener('blur', terminar);
                linea.contentEditable = 'false';
                el.valor = linea.innerText.replace(/\n$/, '');
                this.editandoTexto = false;
                this.renderSeleccionado();
                this.registrarCambio(true);
            };
            linea.addEventListener('blur', terminar);
        },

        /* ---------- teclado ---------- */

        teclado(e) {
            const enCampo = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) || document.activeElement.isContentEditable;
            const ctrl = e.ctrlKey || e.metaKey;
            if (ctrl && e.key.toLowerCase() === 's') {
                e.preventDefault();
                return this.guardarDiseno();
            }
            if (enCampo) {
                if (e.key === 'Escape') document.activeElement.blur();
                return;
            }
            if (ctrl && e.key.toLowerCase() === 'z' && !e.shiftKey) {
                e.preventDefault();
                return this.deshacer();
            }
            if (ctrl && (e.key.toLowerCase() === 'y' || (e.key.toLowerCase() === 'z' && e.shiftKey))) {
                e.preventDefault();
                return this.rehacer();
            }
            if (ctrl && e.key.toLowerCase() === 'd') {
                e.preventDefault();
                return this.duplicar();
            }
            if (e.key === 'Delete' || e.key === 'Backspace') {
                if (this.sel) {
                    e.preventDefault();
                    this.borrar();
                }
                return;
            }
            if (e.key === 'Escape') return this.seleccionar(null);
            const paso = e.shiftKey ? 5 : 1;
            const flechas = { ArrowLeft: [-paso, 0], ArrowRight: [paso, 0], ArrowUp: [0, -paso], ArrowDown: [0, paso] };
            if (flechas[e.key] && this.sel) {
                e.preventDefault();
                this.mover(...flechas[e.key]);
            }
        },

        /* ---------- vista previa con alumnos reales ---------- */

        async elegirAlumno() {
            if (!this.alumnoId) {
                this.datos.campos = clonar(this.cfg.datos.campos);
                this.datos.foto = null;
            } else {
                const r = await pedir(this.cfg.urls.alumno.replace('__ID__', this.alumnoId));
                this.datos.campos = r.campos;
                this.datos.foto = r.foto;
            }
            this.render();
        },

        async cargarGrupo() {
            try {
                const r = await pedir(this.cfg.urls.grupo);
                this.datos.alumnos = r.alumnos;
                this.render();
            } catch (e) {}
        },

        async abrirVistaPrevia() {
            this.vistaPrevia.abierta = true;
            this.vistaPrevia.cargando = true;
            this.vistaPrevia.html = '';
            try {
                this.vistaPrevia.html = await pedir(
                    this.cfg.urls.vistaPrevia,
                    'POST',
                    { variante: this.cfg.variante, sexo: this.cfg.sexo, alumno_id: this.alumnoId || null, layout: this.layout },
                    true
                );
            } catch (e) {
                this.vistaPrevia.html = '<p style="font:14px sans-serif;padding:20px;color:#b91c1c">' + e.message + '</p>';
            }
            this.vistaPrevia.cargando = false;
        },

        /* ---------- biblioteca de imágenes ---------- */

        async abrirBiblioteca(modo) {
            Object.assign(this.biblioteca, { abierta: true, modo, error: '', tipo: modo === 'fondo' ? 'fondo' : 'dibujo' });
            this.biblioteca.cargando = true;
            try {
                this.biblioteca.lista = await pedir(this.cfg.urls.biblioteca);
            } catch (e) {
                this.biblioteca.error = e.message;
            }
            this.biblioteca.cargando = false;
        },

        get imagenesFiltradas() {
            const f = this.biblioteca.filtro;
            return this.biblioteca.lista.filter((i) => f === 'todas' || i.origen === f || i.tipo === f);
        },

        usarImagen(img) {
            this.datos.imagenes[img.id] = img.url;
            if (this.biblioteca.modo === 'fondo') {
                this.layout.hoja.fondo.imagen_id = img.id;
                this.layout.hoja.fondo.ajuste = 'cover';
                this.cambioFondo();
            } else if (this.biblioteca.modo === 'reemplazar' && this.sel && this.sel.tipo === 'imagen') {
                this.sel.imagen_id = img.id;
                this.cambio();
            } else {
                const ancho = 80;
                const alto = img.proporcion ? Math.round((ancho / img.proporcion) * 10) / 10 : 80;
                this.agregar('imagen', { imagen_id: img.id, ancho, alto: Math.min(alto, 200), x: (HOJA.ancho - ancho) / 2, y: Math.max(0, (HOJA.alto - alto) / 2) });
            }
            this.biblioteca.abierta = false;
        },

        quitarFondoImagen() {
            delete this.layout.hoja.fondo.imagen_id;
            delete this.layout.hoja.fondo.ajuste;
            this.cambioFondo();
        },

        async subirImagen(e) {
            const archivo = this.$refs.archivoImagen.files[0];
            if (!archivo) return;
            if (!this.biblioteca.derechos) {
                this.biblioteca.error = 'Confirmá que tenés derecho a usar la imagen.';
                return;
            }
            const fd = new FormData();
            fd.append('archivo', archivo);
            fd.append('tipo', this.biblioteca.tipo);
            fd.append('derechos', '1');
            fd.append('compartida', this.biblioteca.compartida ? '1' : '0');
            this.biblioteca.subiendo = true;
            this.biblioteca.error = '';
            try {
                const img = await pedir(this.cfg.urls.subirImagen, 'POST', fd);
                this.biblioteca.lista.unshift(img);
                this.$refs.archivoImagen.value = '';
                this.usarImagen(img);
            } catch (err) {
                this.biblioteca.error = err.message;
            }
            this.biblioteca.subiendo = false;
        },
    };
}

Alpine.data('editorPortada', editorPortada);
window.Alpine = Alpine;
Alpine.start();
