<?php

namespace App\Http\Controllers;

use App\Actions\GuardarImagen;
use App\Enums\TipoImagen;
use App\Models\Imagen;
use App\Support\Archivos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Biblioteca de imágenes para el editor (JSON). */
class BibliotecaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(
            Imagen::disponiblesPara($user)->latest()->get()->map(fn (Imagen $i) => [
                'id' => $i->id,
                'nombre' => $i->nombre,
                'tipo' => $i->tipo->value,
                'url' => Archivos::imagen($i),
                'origen' => $i->escuela_id === null ? 'sistema' : ($i->user_id === null ? 'escuela' : 'mia'),
                'proporcion' => $i->ancho_px && $i->alto_px ? round($i->ancho_px / $i->alto_px, 4) : null,
            ])
        );
    }

    public function store(Request $request, GuardarImagen $guardar): JsonResponse
    {
        Gate::authorize('create', Imagen::class);

        $datos = $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,svg'],
            'tipo' => ['required', Rule::enum(TipoImagen::class)],
            'nombre' => ['nullable', 'string', 'max:120'],
            'derechos' => ['accepted'],
            'compartida' => ['boolean'],
        ], ['derechos.accepted' => 'Tenés que confirmar que tenés derecho a usar esta imagen.']);

        $compartida = $request->boolean('compartida') && $request->user()->esDirectivo();
        $imagen = $guardar($request->file('archivo'), $request->user(), TipoImagen::from($datos['tipo']), $compartida, $datos['nombre'] ?? null);

        return response()->json([
            'id' => $imagen->id,
            'nombre' => $imagen->nombre,
            'tipo' => $imagen->tipo->value,
            'url' => Archivos::imagen($imagen),
            'origen' => $compartida ? 'escuela' : 'mia',
            'proporcion' => $imagen->ancho_px ? round($imagen->ancho_px / $imagen->alto_px, 4) : null,
        ], 201);
    }
}
