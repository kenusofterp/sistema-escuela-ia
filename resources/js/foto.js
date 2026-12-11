/**
 * Encuadre de la foto del alumno (4:5) con Cropper.js. Se carga a demanda:
 * Cropper y su CSS solo se bajan cuando la maestra elige o ajusta una foto.
 *
 * Al elegir una foto nueva, se achica en el navegador a 1600 px (eso además
 * "aplica" la rotación EXIF de los celulares) y se suben dos archivos: la
 * foto ya encuadrada (600 × 750) y esa original, junto con el encuadre. Así
 * después se puede "Ajustar encuadre" sobre la original sin perder calidad.
 */
const ANCHO = 600;
const ALTO = 750;
const LADO_ORIGINAL = 1600;
const PASO_MOVER = 10; // px de pantalla por clic en las flechas

async function cargarCropper() {
    const [{ default: Cropper }] = await Promise.all([import('cropperjs'), import('cropperjs/dist/cropper.css')]);
    return Cropper;
}

function aImagen(url) {
    return new Promise((ok, error) => {
        const img = new Image();
        img.onload = () => ok(img);
        img.onerror = error;
        img.src = url;
    });
}

function aBlob(canvas, calidad = 0.9) {
    return new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', calidad));
}

/** Achica la foto a LADO_ORIGINAL como máximo, ya derecha, sobre fondo blanco. */
async function achicar(archivo) {
    const url = URL.createObjectURL(archivo);
    try {
        const img = await aImagen(url); // el navegador ya respeta la orientación EXIF
        const escala = Math.min(1, LADO_ORIGINAL / Math.max(img.naturalWidth, img.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(img.naturalWidth * escala);
        canvas.height = Math.round(img.naturalHeight * escala);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        return await aBlob(canvas, 0.9);
    } finally {
        URL.revokeObjectURL(url);
    }
}

export default function recorteFoto($wire) {
    let cropper = null;
    let original = null; // Blob de la foto nueva; null al reencuadrar la guardada

    return {
        cargada: false,
        subiendo: false,
        ajustando: false,

        async elegir(evento) {
            const archivo = evento.target.files[0];
            evento.target.value = ''; // permite volver a elegir el mismo archivo
            if (!archivo) return;
            if (!archivo.type.startsWith('image/')) {
                alert('Elegí una imagen (JPG, PNG o WebP).');
                return;
            }
            let blob;
            try {
                blob = await achicar(archivo);
            } catch (e) {
                alert('No se pudo abrir esa imagen. Probá con otra (JPG, PNG o WebP).');
                return;
            }
            await this.abrirEditor(blob, null);
            original = blob;
            this.ajustando = false;
        },

        /** Reencuadra la original guardada, arrancando desde el encuadre anterior. */
        async ajustar(url, recorte) {
            let blob;
            try {
                const r = await fetch(url, { credentials: 'same-origin' });
                if (!r.ok) throw new Error(r.status);
                blob = await r.blob();
            } catch (e) {
                alert('No se pudo abrir la foto guardada. Recargá la página y probá de nuevo.');
                return;
            }
            await this.abrirEditor(blob, recorte);
            original = null;
            this.ajustando = true;
        },

        async abrirEditor(blob, recorte) {
            const Cropper = await cargarCropper();
            this.limpiar();

            const img = this.$refs.imagen;
            img.src = URL.createObjectURL(blob);
            img.classList.remove('hidden');
            await img.decode().catch(() => {});
            this.cargada = true; // muestra la vista previa antes de que Cropper la mida
            await this.$nextTick();

            cropper = new Cropper(img, {
                aspectRatio: ANCHO / ALTO,
                viewMode: 0, // permite alejar más allá del borde (queda blanco)
                autoCropArea: 0.85,
                dragMode: 'move',
                cropBoxMovable: true,
                cropBoxResizable: true,
                toggleDragModeOnDblclick: false,
                background: true,
                responsive: true,
                checkOrientation: false, // ya viene derecha
                checkCrossOrigin: false,
                preview: this.$refs.vista,
                ready() {
                    if (recorte && recorte.width) cropper.setData(recorte);
                },
            });
            this.cargada = true;
        },

        zoom(cuanto) {
            cropper && cropper.zoom(cuanto);
        },

        mover(dx, dy) {
            cropper && cropper.move(dx * PASO_MOVER, dy * PASO_MOVER);
        },

        girar(grados) {
            cropper && cropper.rotate(grados);
        },

        espejar() {
            if (!cropper) return;
            cropper.scaleX(-(cropper.getData().scaleX || 1));
        },

        restablecer() {
            cropper && cropper.reset();
        },

        async subir() {
            if (!cropper || this.subiendo) return;
            this.subiendo = true;
            try {
                const canvas = cropper.getCroppedCanvas({
                    width: ANCHO,
                    height: ALTO,
                    fillColor: '#ffffff',
                    imageSmoothingQuality: 'high',
                });
                const blob = await aBlob(canvas, 0.92);
                const subir = (campo, b, nombre) =>
                    new Promise((ok, error) => $wire.upload(campo, new File([b], nombre, { type: 'image/jpeg' }), ok, error));

                await subir('foto', blob, 'foto.jpg');
                if (original) await subir('original', original, 'original.jpg');
                await $wire.guardar(cropper.getData(true));
            } catch (e) {
                alert('No se pudo subir la foto. Probá de nuevo.');
            } finally {
                this.subiendo = false;
            }
        },

        limpiar() {
            if (cropper) {
                cropper.destroy();
                cropper = null;
            }
            const img = this.$refs.imagen;
            if (img && img.src) {
                URL.revokeObjectURL(img.src);
                img.removeAttribute('src');
                img.classList.add('hidden');
            }
            if (this.$refs.vista) this.$refs.vista.innerHTML = '';
            original = null;
            this.cargada = false;
            this.ajustando = false;
        },

        destroy() {
            this.limpiar();
        },
    };
}
