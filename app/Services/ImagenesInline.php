<?php

namespace App\Services;

use App\Models\Escuela;
use App\Models\Imagen;
use Illuminate\Support\Facades\Storage;

/**
 * Convierte archivos del disco privado en data URIs para incrustarlos en el
 * HTML del PDF: Chromium no pide nada por HTTP ni ve el disco.
 */
class ImagenesInline
{
    /** @var array<string, string|null> */
    private array $cache = [];

    public function archivo(?string $path, ?string $mime = null): ?string
    {
        if (! $path) {
            return null;
        }

        return $this->cache[$path] ??= $this->leer($path, $mime);
    }

    public function logo(Escuela $escuela): ?string
    {
        return $this->archivo($escuela->logo_path);
    }

    /**
     * Imágenes del layout, solo si son globales o de la escuela del curso.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function imagenes(array $ids, int $escuelaId): array
    {
        if ($ids === []) {
            return [];
        }

        return Imagen::withoutGlobalScopes()
            ->whereIn('id', array_unique($ids))
            ->where(fn ($q) => $q->whereNull('escuela_id')->orWhere('escuela_id', $escuelaId))
            ->get()
            ->mapWithKeys(fn (Imagen $i) => [$i->id => $this->archivo($i->path, $i->mime)])
            ->filter()
            ->all();
    }

    private function leer(string $path, ?string $mime): ?string
    {
        $disco = Storage::disk('local');
        if (! $disco->exists($path)) {
            return null;
        }

        $mime ??= $disco->mimeType($path) ?: 'application/octet-stream';
        if ($mime === 'image/svg') {
            $mime = 'image/svg+xml';
        }

        return 'data:'.$mime.';base64,'.base64_encode($disco->get($path));
    }
}
