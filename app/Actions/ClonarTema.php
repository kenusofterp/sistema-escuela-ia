<?php

namespace App\Actions;

use App\Models\Imagen;
use App\Models\Tema;
use App\Models\User;
use App\Services\ArmadorDocumento;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Copia un tema (sus variantes ya guardadas, no el borrador) como diseño
 * propio de un usuario. Así copiar de un tema base, de otro curso o del año
 * anterior nunca modifica el original. Las imágenes privadas de otra persona
 * también se copian: si no, el nuevo dueño no las vería en el editor y las
 * perdería cuando la dueña las borre.
 */
class ClonarTema
{
    public function __construct(private ArmadorDocumento $armador) {}

    /** @param  ?int  $escuelaId  escuela de la copia; por defecto, la escuela activa del dueño */
    public function __invoke(Tema $origen, User $duenio, ?string $nombre = null, bool $deLaEscuela = false, ?int $escuelaId = null): Tema
    {
        $escuelaId ??= $duenio->escuela_id;
        $userId = $deLaEscuela ? null : $duenio->id;

        $layouts = array_filter([
            'layout_portada' => $origen->layout_portada,
            'layout_grupal' => $origen->layout_grupal,
            'layout_extra' => $origen->layout_extra,
        ], fn ($l) => $l !== null);
        $nuevas = $this->copiarImagenes($origen, $layouts, $escuelaId, $userId);

        return Tema::create([
            'escuela_id' => $escuelaId,
            'user_id' => $userId,
            'nombre' => mb_substr($nombre ?? $origen->nombre, 0, 120),
            'para_sexo' => $origen->para_sexo,
            ...array_map(fn (array $l) => $this->reemplazarImagenes($l, $nuevas), $layouts),
            'version' => 1,
            'activo' => true,
        ]);
    }

    /**
     * Copia las imágenes que el nuevo dueño no puede usar (las privadas de otra persona).
     *
     * @return array<int, int> id original => id de la copia
     */
    private function copiarImagenes(Tema $origen, array $layouts, ?int $escuelaId, ?int $userId): array
    {
        $ids = collect($layouts)->flatMap(fn (array $l) => $this->armador->imagenesDelLayout($l))->unique();
        if ($ids->isEmpty() || $origen->escuela_id === null) {
            return [];
        }

        $disco = Storage::disk('local');
        $nuevas = [];
        $privadas = Imagen::withoutGlobalScopes()->whereIn('id', $ids)
            ->where('escuela_id', $origen->escuela_id)->whereNotNull('user_id')->get();

        foreach ($privadas as $imagen) {
            if ($imagen->user_id === $userId && $imagen->escuela_id === $escuelaId) {
                continue;
            }

            $copia = Imagen::withoutGlobalScopes()->where('copiada_de_id', $imagen->id)
                ->where('escuela_id', $escuelaId)->where('user_id', $userId)->first();

            if (! $copia) {
                $path = "imagenes/{$escuelaId}/".Str::uuid().'.'.pathinfo($imagen->path, PATHINFO_EXTENSION);
                if (! $disco->exists($imagen->path) || ! $disco->copy($imagen->path, $path)) {
                    continue;
                }
                $copia = $imagen->replicate()->fill([
                    'escuela_id' => $escuelaId, 'user_id' => $userId, 'path' => $path, 'copiada_de_id' => $imagen->id,
                ]);
                $copia->save();
            }
            $nuevas[$imagen->id] = $copia->id;
        }

        return $nuevas;
    }

    /** @param  array<int, int>  $nuevas */
    private function reemplazarImagenes(array $layout, array $nuevas): array
    {
        $fondo = $layout['hoja']['fondo']['imagen_id'] ?? null;
        if ($fondo && isset($nuevas[$fondo])) {
            $layout['hoja']['fondo']['imagen_id'] = $nuevas[$fondo];
        }
        foreach ($layout['elementos'] ?? [] as $i => $el) {
            $id = $el['imagen_id'] ?? null;
            if ($id && isset($nuevas[$id])) {
                $layout['elementos'][$i]['imagen_id'] = $nuevas[$id];
            }
        }

        return $layout;
    }
}
