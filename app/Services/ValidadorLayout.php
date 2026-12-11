<?php

namespace App\Services;

use App\Models\Imagen;
use App\Support\Fuentes;
use Illuminate\Validation\ValidationException;

/**
 * Valida y normaliza un layout que llega del editor. Solo deja pasar claves
 * conocidas con valores en rango; el resto se descarta. Las imágenes tienen
 * que ser globales o de la escuela del usuario.
 */
class ValidadorLayout
{
    public const MAX_ELEMENTOS = 120;

    public const TIPOS = ['texto', 'campo', 'logo', 'imagen', 'foto_alumno', 'grilla', 'forma'];

    private const FORMAS = ['rectangulo', 'redondeado', 'ovalo', 'circulo'];

    /** @var list<string> */
    private array $errores = [];

    private ?int $escuelaId = null;

    /** @var array<int, bool> */
    private array $imagenesOk = [];

    /** @param 'portada'|'grupal'|'extra' $variante */
    public function validar(mixed $layout, string $variante, ?int $escuelaId): array
    {
        $this->errores = [];
        $this->escuelaId = $escuelaId;

        if (! is_array($layout) || ! isset($layout['elementos']) || ! is_array($layout['elementos'])) {
            throw ValidationException::withMessages(['layout' => 'El diseño no tiene el formato esperado.']);
        }
        if (count($layout['elementos']) > self::MAX_ELEMENTOS) {
            throw ValidationException::withMessages(['layout' => 'El diseño tiene demasiados elementos (máximo '.self::MAX_ELEMENTOS.').']);
        }

        $this->precargarImagenes($layout);

        $limpio = [
            'hoja' => ['fondo' => $this->fondo($layout['hoja']['fondo'] ?? [])],
            'elementos' => [],
        ];

        $ids = [];
        $grillas = 0;
        foreach (array_values($layout['elementos']) as $i => $el) {
            if (! is_array($el) || ! in_array($el['tipo'] ?? null, self::TIPOS, true)) {
                $this->errores[] = "Elemento {$i}: tipo desconocido.";

                continue;
            }
            if ($el['tipo'] === 'grilla') {
                if ($variante !== 'grupal') {
                    $this->errores[] = 'La grilla de alumnos solo va en la hoja grupal.';

                    continue;
                }
                $grillas++;
            }
            if ($el['tipo'] === 'foto_alumno' && $variante !== 'portada') {
                $this->errores[] = 'La foto del alumno solo va en la portada individual.';

                continue;
            }

            $nuevo = $this->elemento($el, $i);
            while (in_array($nuevo['id'], $ids, true)) {
                $nuevo['id'] .= '_';
            }
            $ids[] = $nuevo['id'];
            $limpio['elementos'][] = $nuevo;
        }

        if ($grillas > 1) {
            $this->errores[] = 'La hoja grupal lleva una sola grilla de alumnos.';
        }

        if ($this->errores) {
            throw ValidationException::withMessages(['layout' => $this->errores]);
        }

        return $limpio;
    }

    private function elemento(array $el, int $i): array
    {
        $tipo = $el['tipo'];
        $n = [
            'id' => preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) ($el['id'] ?? '')) ? $el['id'] : 'e'.$i,
            'tipo' => $tipo,
            'x' => $this->num($el['x'] ?? 0, -297, 594),
            'y' => $this->num($el['y'] ?? 0, -210, 420),
            'ancho' => $this->num($el['ancho'] ?? 20, 1, 600),
            'alto' => $this->num($el['alto'] ?? 10, 1, 420),
            'rotacion' => $this->num($el['rotacion'] ?? 0, -360, 360),
            'z' => (int) $this->num($el['z'] ?? 1, 0, 999),
        ];
        if (! empty($el['bloqueado'])) {
            $n['bloqueado'] = true;
        }
        if (isset($el['opacidad']) && $el['opacidad'] !== '' && $el['opacidad'] !== null) {
            $n['opacidad'] = $this->num($el['opacidad'], 0, 1);
        }

        switch ($tipo) {
            case 'texto':
            case 'campo':
                $n['valor'] = mb_substr(strip_tags((string) ($el['valor'] ?? '')), 0, 500);
                $n['estilo'] = $this->estiloTexto($el['estilo'] ?? []);
                break;
            case 'imagen':
                $n['imagen_id'] = $this->imagenId($el['imagen_id'] ?? null, "Elemento {$i}");
                $n['ajuste'] = in_array($el['ajuste'] ?? null, ['contain', 'cover', 'fill'], true) ? $el['ajuste'] : 'contain';
                if ($d = $this->difuminado($el['difuminado'] ?? null)) {
                    $n['difuminado'] = $d;
                }
                break;
            case 'foto_alumno':
                $n['forma'] = $this->forma($el['forma'] ?? 'ovalo');
                $n['marco'] = $this->marco($el['marco'] ?? null);
                break;
            case 'forma':
                $n['forma'] = $this->forma($el['forma'] ?? 'rectangulo');
                $n['relleno'] = $this->color($el['relleno'] ?? 'transparent', true);
                $n['marco'] = $this->marco($el['marco'] ?? null);
                break;
            case 'grilla':
                $g = is_array($el['grilla'] ?? null) ? $el['grilla'] : [];
                $col = $g['columnas'] ?? 'auto';
                $n['grilla'] = [
                    'columnas' => $col === 'auto' || $col === '' || $col === null ? 'auto' : (int) $this->num($col, 1, 10),
                    'forma' => $this->forma($g['forma'] ?? 'ovalo'),
                    'separacion' => $this->num($g['separacion'] ?? 3, 0, 30),
                    'marco' => $this->marco($g['marco'] ?? null),
                    'nombre' => $this->estiloTexto($g['nombre'] ?? []),
                ];
                break;
        }

        return $n;
    }

    private function estiloTexto(mixed $e): array
    {
        $e = is_array($e) ? $e : [];
        $s = [
            'fuente' => Fuentes::existe($e['fuente'] ?? null) ? $e['fuente'] : config('portadas.fuente_por_defecto'),
            'tamano' => $this->num($e['tamano'] ?? 24, 4, 300),
            'color' => $this->color($e['color'] ?? '#000000'),
            'alinear' => in_array($e['alinear'] ?? null, ['left', 'center', 'right'], true) ? $e['alinear'] : 'center',
        ];
        foreach (['negrita', 'cursiva', 'mayusculas', 'ajustar_ancho'] as $b) {
            if (! empty($e[$b])) {
                $s[$b] = true;
            }
        }
        if (in_array($e['vertical'] ?? null, ['arriba', 'abajo'], true)) {
            $s['vertical'] = $e['vertical'];
        }
        if (isset($e['interlineado']) && $e['interlineado'] !== '') {
            $s['interlineado'] = $this->num($e['interlineado'], 0.6, 3);
        }
        if (! empty($e['espaciado'])) {
            $s['espaciado'] = $this->num($e['espaciado'], -5, 20);
        }
        if (is_array($e['contorno'] ?? null) && (float) ($e['contorno']['ancho'] ?? 0) > 0) {
            $s['contorno'] = [
                'color' => $this->color($e['contorno']['color'] ?? '#ffffff'),
                'ancho' => $this->num($e['contorno']['ancho'], 0, 5),
            ];
        }

        return $s;
    }

    private function fondo(mixed $f): array
    {
        $f = is_array($f) ? $f : [];
        $n = ['color' => $this->color($f['color'] ?? '#ffffff')];
        if (! empty($f['imagen_id'])) {
            $n['imagen_id'] = $this->imagenId($f['imagen_id'], 'Fondo');
            $n['ajuste'] = in_array($f['ajuste'] ?? null, ['contain', 'cover', 'fill'], true) ? $f['ajuste'] : 'cover';
            if ($d = $this->difuminado($f['difuminado'] ?? null)) {
                $n['difuminado'] = $d;
            }
        }

        return $n;
    }

    /** Borde difuminado de una imagen: un lado, los dos costados o todo el borde. */
    private function difuminado(mixed $d): ?array
    {
        if (! is_array($d) || ! in_array($d['lado'] ?? null, ['izquierda', 'derecha', 'arriba', 'abajo', 'costados', 'borde'], true)) {
            return null;
        }

        return ['lado' => $d['lado'], 'cantidad' => $this->num($d['cantidad'] ?? 30, 1, 90)];
    }

    private function marco(mixed $m): ?array
    {
        if (! is_array($m) || (float) ($m['ancho'] ?? 0) <= 0) {
            return null;
        }

        return ['color' => $this->color($m['color'] ?? '#000000'), 'ancho' => $this->num($m['ancho'], 0, 10)];
    }

    private function forma(mixed $f): string
    {
        return in_array($f, self::FORMAS, true) ? $f : 'rectangulo';
    }

    private function color(mixed $c, bool $permiteTransparente = false): string
    {
        $c = strtolower(trim((string) $c));
        if ($permiteTransparente && $c === 'transparent') {
            return $c;
        }

        return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $c) ? $c : '#000000';
    }

    private function num(mixed $v, float $min, float $max): float|int
    {
        $v = is_numeric($v) ? (float) $v : $min;
        $v = round(max($min, min($max, $v)), 2);

        return floor($v) == $v ? (int) $v : $v;
    }

    private function imagenId(mixed $id, string $donde): ?int
    {
        $id = (int) $id;
        if ($id <= 0 || ! ($this->imagenesOk[$id] ?? false)) {
            $this->errores[] = "{$donde}: la imagen no existe o no se puede usar.";

            return null;
        }

        return $id;
    }

    private function precargarImagenes(array $layout): void
    {
        $ids = array_filter(array_merge(
            [(int) ($layout['hoja']['fondo']['imagen_id'] ?? 0)],
            array_map(fn ($e) => (int) (is_array($e) ? ($e['imagen_id'] ?? 0) : 0), $layout['elementos']),
        ));

        $this->imagenesOk = Imagen::withoutGlobalScopes()
            ->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNull('escuela_id')->orWhere('escuela_id', $this->escuelaId))
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [$id => true])
            ->all();
    }
}
