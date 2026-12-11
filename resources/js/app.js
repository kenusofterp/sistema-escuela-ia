/**
 * Componentes Alpine de las pantallas con Livewire (Livewire trae su Alpine).
 * Las librerías pesadas (Cropper, Sortable) se cargan a demanda.
 */
import recorteFoto from './foto.js';

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.data('recorteFoto', recorteFoto);

    /**
     * x-ordenable="varon": reordenar alumnos arrastrando la manija (.asa).
     * Al soltar llama a ordenar(sexo, [ids]) del componente Livewire.
     */
    Alpine.directive('ordenable', (el, { expression }, { cleanup }) => {
        let sortable = null;
        let vivo = true;
        import('sortablejs').then(({ default: Sortable }) => {
            if (!vivo) return;
            sortable = Sortable.create(el, {
                handle: '.asa',
                draggable: 'li[data-alumno]',
                animation: 150,
                ghostClass: 'opacity-40',
                onEnd: (e) => {
                    if (e.oldIndex === e.newIndex) return;
                    const ids = [...el.querySelectorAll(':scope > li[data-alumno]')].map((li) => Number(li.dataset.alumno));
                    const raiz = el.closest('[wire\\:id]');
                    window.Livewire.find(raiz.getAttribute('wire:id')).call('ordenar', expression, ids);
                },
            });
        });
        cleanup(() => {
            vivo = false;
            sortable && sortable.destroy();
        });
    });
});
