<?php

namespace App\Support;

/** @font-face de las fuentes decorativas locales (config/portadas.php). */
class Fuentes
{
    /** @return list<string> */
    public static function nombres(): array
    {
        return array_keys(config('portadas.fuentes'));
    }

    public static function existe(?string $nombre): bool
    {
        return $nombre !== null && array_key_exists($nombre, config('portadas.fuentes'));
    }

    /**
     * @param  bool  $inline  true: woff2 incrustado en base64 (PDF, sin red);
     *                        false: URL pública (editor en el navegador).
     */
    public static function css(bool $inline): string
    {
        $css = '';
        foreach (config('portadas.fuentes') as $nombre => [$normal, $negrita]) {
            foreach ([400 => $normal, 700 => $negrita] as $peso => $archivo) {
                if (! $archivo) {
                    continue;
                }
                $css .= sprintf(
                    "@font-face{font-family:'%s';src:url(%s) format('woff2');font-weight:%d;font-style:normal;font-display:block}\n",
                    $nombre,
                    $inline ? self::dataUri($archivo) : asset('fonts/portadas/'.$archivo),
                    $peso,
                );
            }
        }

        return $css;
    }

    private static function dataUri(string $archivo): string
    {
        static $cache = [];

        return $cache[$archivo] ??= 'data:font/woff2;base64,'.base64_encode(
            file_get_contents(public_path('fonts/portadas/'.$archivo))
        );
    }
}
