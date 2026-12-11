<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Log de accesos a fotos de alumnos (privacidad de menores). */
class AccesoArchivo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'accesos_archivos';

    protected $fillable = ['escuela_id', 'user_id', 'tipo', 'ref_id', 'ip'];

    public static function registrar(Request $request, string $tipo, int $id): void
    {
        static::create([
            'escuela_id' => $request->user()?->escuela_id,
            'user_id' => $request->user()?->id,
            'tipo' => $tipo,
            'ref_id' => $id,
            'ip' => $request->ip(),
        ]);
    }
}
