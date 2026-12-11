<?php

namespace App\Services;

use App\Enums\Sexo;

/**
 * Layouts de los temas base (originales, sin personajes con licencia).
 * Los usa el seeder de temas globales y, como emergencia, el ResolutorTema.
 */
class LayoutsBase
{
    public static function basicoPortada(): array
    {
        return [
            'hoja' => ['fondo' => ['color' => '#ffffff']],
            'elementos' => [
                self::texto('t1', 'MIS TRABAJITOS', 20, 25, 257, 30, ['fuente' => 'Bungee', 'tamano' => 44, 'color' => '#333333']),
                self::texto('t2', '{apellido}', 20, 75, 257, 28, ['fuente' => 'Fredoka', 'tamano' => 40, 'negrita' => true, 'mayusculas' => true, 'ajustar_ancho' => true], 'campo'),
                self::texto('t3', '{nombre}', 20, 103, 257, 20, ['fuente' => 'Fredoka', 'tamano' => 28, 'mayusculas' => true, 'ajustar_ancho' => true], 'campo'),
                self::texto('t4', '{seño}', 20, 135, 257, 14, ['fuente' => 'Patrick Hand', 'tamano' => 24], 'campo'),
                ['id' => 'l1', 'tipo' => 'logo', 'x' => 128.5, 'y' => 155, 'ancho' => 40, 'alto' => 30, 'rotacion' => 0, 'z' => 2],
                self::texto('t5', '{escuela}', 20, 188, 257, 12, ['fuente' => 'Fredoka', 'tamano' => 14], 'campo'),
            ],
        ];
    }

    public static function basicoGrupal(Sexo $sexo): array
    {
        return [
            'hoja' => ['fondo' => ['color' => '#ffffff']],
            'elementos' => [
                self::texto('g1', $sexo->tituloGrupal(), 20, 6, 257, 24, ['fuente' => 'Bungee', 'tamano' => 34, 'color' => '#333333']),
                self::grilla('g2', 10, 34, 277, 160, []),
                self::texto('g3', '{curso} · {seño} · {anio}', 10, 197, 277, 9, ['fuente' => 'Fredoka', 'tamano' => 13], 'campo'),
            ],
        ];
    }

    /**
     * @param  array{fondo:?int, ilustracion:?int, banda:?int}  $img  ids de imagenes
     * @param  array{fondo:string, primario:string, secundario:string, claro:string}  $c  colores
     */
    public static function portadaIlustrada(array $img, array $c): array
    {
        $elementos = [
            ['id' => 'i1', 'tipo' => 'imagen', 'imagen_id' => $img['ilustracion'], 'x' => 0, 'y' => 0, 'ancho' => 128, 'alto' => 210, 'rotacion' => 0, 'z' => 1, 'ajuste' => 'cover', 'bloqueado' => true],
            self::texto('t1', 'MIS TRABAJITOS', 136, 16, 152, 26, ['fuente' => 'Bungee', 'tamano' => 32, 'color' => $c['primario']]),
            ['id' => 'f1', 'tipo' => 'forma', 'x' => 140, 'y' => 52, 'ancho' => 144, 'alto' => 62, 'rotacion' => 0, 'z' => 2, 'forma' => 'redondeado', 'relleno' => $c['claro'], 'marco' => ['color' => $c['secundario'], 'ancho' => 0.8]],
            self::texto('t2', '{apellido}', 146, 58, 132, 26, ['fuente' => 'Luckiest Guy', 'tamano' => 40, 'color' => $c['secundario'], 'mayusculas' => true, 'ajustar_ancho' => true], 'campo', 3),
            self::texto('t3', '{nombre}', 146, 84, 132, 22, ['fuente' => 'Fredoka', 'tamano' => 26, 'negrita' => true, 'color' => $c['primario'], 'mayusculas' => true, 'ajustar_ancho' => true], 'campo', 3),
            self::texto('t4', '{curso} · Turno {turno} · {anio}', 136, 120, 152, 11, ['fuente' => 'Fredoka', 'tamano' => 16, 'color' => $c['primario']], 'campo'),
            self::texto('t5', '{seño}', 136, 134, 152, 15, ['fuente' => 'Patrick Hand', 'tamano' => 26, 'color' => '#333333'], 'campo'),
            ['id' => 'l1', 'tipo' => 'logo', 'x' => 142, 'y' => 160, 'ancho' => 36, 'alto' => 36, 'rotacion' => 0, 'z' => 2],
            self::texto('t6', '{escuela}', 182, 160, 104, 36, ['fuente' => 'Fredoka', 'tamano' => 15, 'negrita' => true, 'color' => $c['primario'], 'alinear' => 'left'], 'campo'),
        ];

        return ['hoja' => ['fondo' => ['color' => $c['fondo']]], 'elementos' => $elementos];
    }

    public static function grupalIlustrada(Sexo $sexo, array $img, array $c): array
    {
        return [
            'hoja' => ['fondo' => ['color' => $c['fondo']]],
            'elementos' => [
                ['id' => 'i1', 'tipo' => 'imagen', 'imagen_id' => $img['banda'], 'x' => 0, 'y' => 0, 'ancho' => 297, 'alto' => 36, 'rotacion' => 0, 'z' => 1, 'ajuste' => 'cover', 'bloqueado' => true],
                self::texto('g1', $sexo->tituloGrupal(), 40, 4, 217, 28, ['fuente' => 'Luckiest Guy', 'tamano' => 38, 'color' => '#ffffff', 'contorno' => ['color' => $c['primario'], 'ancho' => 0.6]], 'texto', 3),
                self::grilla('g2', 10, 40, 277, 152, [
                    'forma' => 'ovalo',
                    'marco' => ['color' => $c['secundario'], 'ancho' => 0.8],
                    'nombre' => ['fuente' => 'Fredoka', 'tamano' => 12, 'negrita' => true, 'color' => $c['primario']],
                ]),
                self::texto('g3', '{curso} · {seño} · {anio}', 10, 196, 230, 10, ['fuente' => 'Fredoka', 'tamano' => 13, 'color' => $c['primario'], 'alinear' => 'left'], 'campo'),
                ['id' => 'l1', 'tipo' => 'logo', 'x' => 271, 'y' => 193, 'ancho' => 16, 'alto' => 15, 'rotacion' => 0, 'z' => 2],
            ],
        ];
    }

    private static function texto(string $id, string $valor, float $x, float $y, float $w, float $h, array $estilo, string $tipo = 'texto', int $z = 3): array
    {
        return [
            'id' => $id, 'tipo' => $tipo, 'valor' => $valor,
            'x' => $x, 'y' => $y, 'ancho' => $w, 'alto' => $h, 'rotacion' => 0, 'z' => $z,
            'estilo' => $estilo + ['alinear' => 'center', 'color' => '#000000'],
        ];
    }

    private static function grilla(string $id, float $x, float $y, float $w, float $h, array $cfg): array
    {
        return [
            'id' => $id, 'tipo' => 'grilla', 'x' => $x, 'y' => $y, 'ancho' => $w, 'alto' => $h, 'rotacion' => 0, 'z' => 2,
            'grilla' => $cfg + [
                'columnas' => 'auto', 'forma' => 'ovalo', 'separacion' => 3,
                'marco' => ['color' => '#333333', 'ancho' => 0.5],
                'nombre' => ['fuente' => 'Fredoka', 'tamano' => 12, 'negrita' => true, 'color' => '#333333'],
            ],
        ];
    }
}
