/*
 * Renderizador de hojas de portada. ÚNICA implementación: la usan el editor
 * (importado por Vite), la vista previa y el PDF (inyectado inline en el HTML
 * que imprime Chromium). Así lo que la maestra ve es lo que se imprime.
 *
 * Es un script clásico (no módulo) que publica window.Portadas.
 *
 * layout = { hoja: { fondo: { color, imagen_id } }, elementos: [ {id, tipo, x, y, ancho, alto, rotacion, z, ...} ] }
 * Todas las medidas en mm; tamaños de fuente en pt.
 *
 * datos = {
 *   campos:   { '{apellido}': 'FRIAS', ... },
 *   logo:     src | null,
 *   imagenes: { [imagen_id]: src },
 *   foto:     src | null                      (portada)
 *   alumnos:  [ { nombre, foto } ]            (grupal)
 *   tramos:   [ { hasta, filas, columnas } ]  (grilla)
 * }
 */
(function (global) {
    'use strict';

    var PT_A_MM = 25.4 / 72;

    var SILUETA =
        'data:image/svg+xml;utf8,' +
        encodeURIComponent(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 100"><rect width="80" height="100" fill="#e9ecef"/>' +
                '<circle cx="40" cy="38" r="17" fill="#c5cbd3"/><path d="M8 100c2-22 15-34 32-34s30 12 32 34z" fill="#c5cbd3"/></svg>'
        );

    function reemplazarCampos(texto, campos, editor) {
        return String(texto == null ? '' : texto).replace(/\{[a-zñ_]+\}/gi, function (m) {
            if (campos && Object.prototype.hasOwnProperty.call(campos, m) && campos[m] !== null && campos[m] !== '') {
                return campos[m];
            }
            return editor ? m : '';
        });
    }

    function num(v, d) {
        v = parseFloat(v);
        return isNaN(v) ? d : v;
    }

    function radioPorForma(forma) {
        switch (forma) {
            case 'circulo':
            case 'ovalo':
                return '50%';
            case 'redondeado':
                return '12%';
            default:
                return '0';
        }
    }

    function aplicarCaja(nodo, el) {
        nodo.style.left = num(el.x, 0) + 'mm';
        nodo.style.top = num(el.y, 0) + 'mm';
        nodo.style.width = num(el.ancho, 10) + 'mm';
        nodo.style.height = num(el.alto, 10) + 'mm';
        nodo.style.zIndex = String(Math.round(num(el.z, 1)));
        var rot = num(el.rotacion, 0);
        nodo.style.transform = rot ? 'rotate(' + rot + 'deg)' : '';
        if (el.opacidad != null && el.opacidad !== '') nodo.style.opacity = String(num(el.opacidad, 1));
    }

    function aplicarEstiloTexto(nodo, e) {
        e = e || {};
        nodo.style.fontFamily = "'" + (e.fuente || 'Fredoka') + "', sans-serif";
        nodo.style.fontSize = num(e.tamano, 24) + 'pt';
        nodo.style.color = e.color || '#000000';
        nodo.style.fontWeight = e.negrita ? '700' : '400';
        nodo.style.fontStyle = e.cursiva ? 'italic' : 'normal';
        nodo.style.textAlign = e.alinear || 'center';
        nodo.style.textTransform = e.mayusculas ? 'uppercase' : 'none';
        nodo.style.letterSpacing = e.espaciado ? num(e.espaciado, 0) + 'mm' : '';
        nodo.style.lineHeight = String(num(e.interlineado, 1.15));
        var c = e.contorno;
        if (c && num(c.ancho, 0) > 0) {
            nodo.style.webkitTextStroke = num(c.ancho, 0) * 2 + 'mm ' + (c.color || '#ffffff');
            nodo.style.paintOrder = 'stroke fill';
        } else {
            nodo.style.webkitTextStroke = '';
        }
        nodo.style.justifyContent = { arriba: 'flex-start', abajo: 'flex-end' }[e.vertical] || 'center';
    }

    function crearTexto(el, datos, opc) {
        var caja = document.createElement('div');
        caja.className = 'pe-texto';
        aplicarEstiloTexto(caja, el.estilo);
        var linea = document.createElement('span');
        linea.className = 'pe-linea';
        linea.textContent = reemplazarCampos(el.valor, datos.campos, opc.editor);
        if (el.estilo && el.estilo.ajustar_ancho) {
            caja.classList.add('pe-ajustar');
            caja.dataset.tamano = String(num(el.estilo.tamano, 24));
        }
        caja.appendChild(linea);
        return caja;
    }

    function crearImg(src, ajuste, alt) {
        var img = document.createElement('img');
        img.className = 'pe-img';
        img.alt = alt || '';
        img.draggable = false;
        img.style.objectFit = ajuste || 'contain';
        if (src) img.src = src;
        return img;
    }

    /**
     * Difumina uno o más bordes de una imagen hasta volverla transparente
     * (máscara CSS: Chromium la respeta igual en pantalla y en el PDF).
     * d = { lado: izquierda|derecha|arriba|abajo|costados|borde, cantidad: % }
     */
    function aplicarDifuminado(nodo, d) {
        if (!d || !d.lado) return;
        var c = Math.min(90, Math.max(1, num(d.cantidad, 30)));
        var hacia = { izquierda: 'to right', derecha: 'to left', arriba: 'to bottom', abajo: 'to top' };
        var mascara;
        var dosCapas = false;
        if (hacia[d.lado]) {
            mascara = 'linear-gradient(' + hacia[d.lado] + ', transparent 0%, #000 ' + c + '%)';
        } else {
            var h = Math.min(c, 50);
            var franja = function (dir) { return 'linear-gradient(' + dir + ', transparent 0%, #000 ' + h + '%, #000 ' + (100 - h) + '%, transparent 100%)'; };
            mascara = d.lado === 'borde' ? franja('to right') + ', ' + franja('to bottom') : franja('to right');
            dosCapas = d.lado === 'borde';
        }
        nodo.style.webkitMaskImage = mascara;
        nodo.style.maskImage = mascara;
        if (dosCapas) {
            nodo.style.webkitMaskComposite = 'source-in';
            nodo.style.maskComposite = 'intersect';
        }
    }

    function crearVacio(texto) {
        var d = document.createElement('div');
        d.className = 'pe-vacio';
        d.textContent = texto;
        return d;
    }

    function aplicarMarco(nodo, marco) {
        if (marco && num(marco.ancho, 0) > 0) {
            nodo.style.border = num(marco.ancho, 0) + 'mm solid ' + (marco.color || '#000');
        }
    }

    /* ---------- grilla de la hoja grupal ---------- */

    function calcularGrilla(n, cfg, tramos, anchoMm, altoMm) {
        cfg = cfg || {};
        tramos = tramos && tramos.length ? tramos : [{ hasta: 36, filas: 6, columnas: 6 }];
        var tramo = tramos[tramos.length - 1];
        for (var i = 0; i < tramos.length; i++) {
            if (n <= tramos[i].hasta) {
                tramo = tramos[i];
                break;
            }
        }
        var columnas, filas;
        var fijas = parseInt(cfg.columnas, 10);
        if (fijas > 0) {
            columnas = fijas;
            filas = Math.max(1, Math.ceil(Math.max(n, 1) / columnas));
        } else {
            columnas = tramo.columnas;
            filas = tramo.filas;
        }
        var sep = num(cfg.separacion, 3);
        var nombre = cfg.nombre || {};
        var altoNombre = num(nombre.tamano, 12) * PT_A_MM * 1.3;
        // Se redondea hacia abajo para que el redondeo no empuje una celda a la fila siguiente.
        var celdaAncho = Math.floor(((anchoMm - sep * (columnas - 1)) / columnas) * 100) / 100;
        var celdaAlto = Math.floor(((altoMm - sep * (filas - 1)) / filas) * 100) / 100;
        var proporcion = cfg.forma === 'circulo' ? 1 : 0.8; // ancho / alto
        var fotoAlto = Math.max(4, Math.min(celdaAlto - altoNombre - 1, (celdaAncho * 0.94) / proporcion));
        return {
            filas: filas,
            columnas: columnas,
            separacion: sep,
            celdaAncho: celdaAncho,
            celdaAlto: celdaAlto,
            fotoAncho: fotoAlto * proporcion,
            fotoAlto: fotoAlto,
            altoNombre: altoNombre,
        };
    }

    function crearGrilla(el, datos, opc) {
        var cfg = el.grilla || {};
        var alumnos = datos.alumnos;
        if ((!alumnos || !alumnos.length) && opc.editor) {
            alumnos = [];
            for (var i = 0; i < (cfg.muestra || 12); i++) alumnos.push({ nombre: 'Nombre', foto: null });
        }
        alumnos = alumnos || [];
        var g = calcularGrilla(alumnos.length, cfg, datos.tramos, num(el.ancho, 100), num(el.alto, 100));
        var cont = document.createElement('div');
        cont.className = 'pe-grilla';
        cont.style.columnGap = g.separacion + 'mm';
        cont.style.rowGap = g.separacion + 'mm';

        alumnos.forEach(function (a) {
            var celda = document.createElement('div');
            celda.className = 'pe-celda';
            celda.style.width = g.celdaAncho + 'mm';
            celda.style.height = g.celdaAlto + 'mm';

            var marco = document.createElement('div');
            marco.className = 'pe-foto';
            marco.style.width = g.fotoAncho + 'mm';
            marco.style.height = g.fotoAlto + 'mm';
            marco.style.borderRadius = radioPorForma(cfg.forma);
            aplicarMarco(marco, cfg.marco);
            marco.appendChild(crearImg(a.foto || SILUETA, 'cover', a.nombre));
            celda.appendChild(marco);

            var nombre = document.createElement('div');
            nombre.className = 'pe-texto pe-ajustar pe-nombre-grilla';
            var est = Object.assign({ tamano: 12, alinear: 'center', fuente: 'Fredoka', negrita: true }, cfg.nombre || {});
            aplicarEstiloTexto(nombre, est);
            nombre.style.width = g.celdaAncho + 'mm';
            nombre.style.height = g.altoNombre + 'mm';
            nombre.dataset.tamano = String(num(est.tamano, 12));
            var linea = document.createElement('span');
            linea.className = 'pe-linea';
            linea.textContent = a.nombre || '';
            nombre.appendChild(linea);
            celda.appendChild(nombre);

            cont.appendChild(celda);
        });
        // Flex con celdas de ancho fijo: las filas incompletas quedan centradas.
        cont.style.display = 'flex';
        cont.style.flexWrap = 'wrap';
        cont.style.justifyContent = 'center';
        cont.style.alignContent = 'center';
        return cont;
    }

    /* ---------- elementos ---------- */

    function crearElemento(el, datos, opc) {
        var nodo = document.createElement('div');
        nodo.className = 'pe-el pe-' + el.tipo;
        if (el.id) nodo.dataset.id = el.id;
        aplicarCaja(nodo, el);

        switch (el.tipo) {
            case 'texto':
            case 'campo':
                nodo.appendChild(crearTexto(el, datos, opc));
                break;
            case 'logo':
                nodo.appendChild(datos.logo ? crearImg(datos.logo, 'contain', 'Logo') : opc.editor ? crearVacio('Logo') : document.createTextNode(''));
                break;
            case 'imagen':
                var src = datos.imagenes && datos.imagenes[el.imagen_id];
                if (src) {
                    var im = crearImg(src, el.ajuste || 'contain');
                    aplicarDifuminado(im, el.difuminado);
                    nodo.appendChild(im);
                } else {
                    nodo.appendChild(opc.editor ? crearVacio('Imagen') : document.createTextNode(''));
                }
                break;
            case 'foto_alumno':
                var foto = document.createElement('div');
                foto.className = 'pe-foto';
                foto.style.width = '100%';
                foto.style.height = '100%';
                foto.style.borderRadius = radioPorForma(el.forma);
                aplicarMarco(foto, el.marco);
                foto.appendChild(crearImg(datos.foto || SILUETA, 'cover', 'Foto'));
                nodo.appendChild(foto);
                break;
            case 'grilla':
                nodo.appendChild(crearGrilla(el, datos, opc));
                break;
            case 'forma':
                var f = document.createElement('div');
                f.className = 'pe-forma';
                f.style.background = el.relleno || 'transparent';
                f.style.borderRadius = radioPorForma(el.forma);
                aplicarMarco(f, el.marco);
                nodo.appendChild(f);
                break;
        }
        return nodo;
    }

    function renderFondo(hojaNodo, fondo, datos) {
        hojaNodo.style.backgroundColor = (fondo && fondo.color) || '#ffffff';
        var viejo = hojaNodo.querySelector(':scope > .pe-fondo');
        if (viejo) viejo.remove();
        if (fondo && fondo.imagen_id && datos.imagenes && datos.imagenes[fondo.imagen_id]) {
            var img = crearImg(datos.imagenes[fondo.imagen_id], fondo.ajuste || 'cover');
            img.classList.add('pe-fondo');
            aplicarDifuminado(img, fondo.difuminado);
            hojaNodo.insertBefore(img, hojaNodo.firstChild);
        }
    }

    /**
     * Dibuja un layout dentro de `hojaNodo` (que pasa a ser la hoja de 297 × 210 mm).
     * opc.editor: muestra marcadores ({apellido}, "Logo") en vez de dejarlos vacíos.
     */
    function renderHoja(hojaNodo, layout, datos, opc) {
        opc = opc || {};
        datos = datos || {};
        layout = layout || { hoja: {}, elementos: [] };
        hojaNodo.classList.add('pe-hoja');
        hojaNodo.innerHTML = '';
        renderFondo(hojaNodo, (layout.hoja || {}).fondo, datos);
        (layout.elementos || []).forEach(function (el) {
            hojaNodo.appendChild(crearElemento(el, datos, opc));
        });
        return hojaNodo;
    }

    /** Reemplaza un solo elemento ya dibujado (el editor lo usa al cambiar propiedades). */
    function renderElemento(hojaNodo, el, datos, opc) {
        var nuevo = crearElemento(el, datos || {}, opc || {});
        var viejo = hojaNodo.querySelector(':scope > .pe-el[data-id="' + el.id + '"]');
        if (viejo) hojaNodo.replaceChild(nuevo, viejo);
        else hojaNodo.appendChild(nuevo);
        ajustarTextos(nuevo);
        return nuevo;
    }

    /**
     * "Ajustar al ancho": baja el tamaño de fuente de a 0,5 pt hasta que el
     * texto entra en una línea (y en el alto de la caja). Mínimo 5 pt.
     */
    function ajustarTextos(raiz) {
        var cajas = raiz.classList && raiz.classList.contains('pe-ajustar') ? [raiz] : [];
        cajas = cajas.concat(Array.prototype.slice.call(raiz.querySelectorAll('.pe-ajustar')));
        cajas.forEach(function (caja) {
            var linea = caja.querySelector('.pe-linea');
            if (!linea) return;
            var tamano = parseFloat(caja.dataset.tamano) || parseFloat(caja.style.fontSize) || 24;
            caja.style.fontSize = tamano + 'pt';
            var guard = 200;
            while (guard-- > 0 && tamano > 5 && (linea.scrollWidth > caja.clientWidth + 0.5 || linea.offsetHeight > caja.clientHeight + 0.5)) {
                tamano -= 0.5;
                caja.style.fontSize = tamano + 'pt';
            }
        });
    }

    function fuentesListas() {
        return document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
    }

    function imagenesListas(raiz) {
        var imgs = Array.prototype.slice.call(raiz.querySelectorAll('img'));
        return Promise.all(
            imgs.map(function (img) {
                if (img.complete) return Promise.resolve();
                return new Promise(function (ok) {
                    img.onload = img.onerror = ok;
                });
            })
        );
    }

    /**
     * Documento para PDF/vista previa: `global` trae lo común (logo, imágenes,
     * fotos por alumno, tramos) y cada página su layout, campos y alumnos.
     * Al terminar deja window.__portadasListas = true (Chromium espera eso).
     */
    function renderDocumento(global, paginas) {
        var cuerpo = document.getElementById('paginas');
        var fotos = global.fotos || {};
        paginas.forEach(function (p) {
            var pagina = document.createElement('div');
            pagina.className = 'pe-pagina';
            var hoja = document.createElement('div');
            pagina.appendChild(hoja);
            cuerpo.appendChild(pagina);
            renderHoja(hoja, p.layout, {
                campos: p.campos,
                logo: global.logo,
                imagenes: global.imagenes,
                tramos: global.tramos,
                foto: p.alumno_id ? fotos[p.alumno_id] : null,
                alumnos: (p.alumnos || []).map(function (a) {
                    return { nombre: a.nombre, foto: fotos[a.id] || null };
                }),
            });
        });
        return fuentesListas()
            .then(function () {
                return imagenesListas(cuerpo);
            })
            .then(function () {
                ajustarTextos(cuerpo);
                global.__listas = true;
                window.__portadasListas = true;
            });
    }

    global.Portadas = {
        renderHoja: renderHoja,
        renderElemento: renderElemento,
        renderDocumento: renderDocumento,
        ajustarTextos: ajustarTextos,
        fuentesListas: fuentesListas,
        calcularGrilla: calcularGrilla,
        reemplazarCampos: reemplazarCampos,
        SILUETA: SILUETA,
    };
})(typeof window !== 'undefined' ? window : this);
