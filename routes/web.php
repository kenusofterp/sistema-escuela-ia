<?php

use App\Http\Controllers\ArchivoController;
use App\Http\Controllers\BibliotecaController;
use App\Http\Controllers\CobrosExportController;
use App\Http\Controllers\EditorController;
use App\Http\Controllers\GeneracionController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\VistaPreviaController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('home');

// Manual de uso (público: no tiene datos de nadie)
Route::get('manual', [ManualController::class, 'show'])->name('manual');
Route::get('manual/pdf', [ManualController::class, 'pdf'])->middleware('throttle:10,1')->name('manual.pdf');

// Invitaciones (pública: la cuenta se crea acá)
Route::middleware('guest')->group(function () {
    Volt::route('invitacion/{token}', 'invitacion.aceptar')->name('invitacion.aceptar');
});

Route::middleware(['auth'])->group(function () {
    // Cada rol aterriza en su pantalla principal
    Route::get('dashboard', function () {
        return auth()->user()->esSuperadmin()
            ? redirect()->route('admin.escuelas')
            : redirect()->route('cursos.index');
    })->name('dashboard');

    // Fotos, logos e imágenes: solo con URL firmada + policy
    Route::get('archivos/{tipo}/{id}', ArchivoController::class)
        ->middleware('signed')
        ->whereNumber('id')
        ->name('archivos.ver');

    Route::middleware('rol:superadmin')->prefix('admin')->name('admin.')->group(function () {
        Volt::route('escuelas', 'admin.escuelas')->name('escuelas');
        Volt::route('escuelas/{escuela}', 'admin.escuela')->whereNumber('escuela')->name('escuela');
        Volt::route('usuarios', 'admin.usuarios')->name('usuarios');
        Volt::route('usuarios/{usuario}', 'admin.usuario')->whereNumber('usuario')->name('usuario');
        Volt::route('grados-y-divisiones', 'admin.grados-divisiones')->name('grados-divisiones');
    });

    Route::middleware('rol:directivo')->prefix('escuela')->name('escuela.')->group(function () {
        Volt::route('datos', 'escuela.datos')->name('datos');
        Volt::route('maestras', 'escuela.maestras')->name('maestras');
        Volt::route('cursos', 'escuela.cursos')->name('cursos');
    });

    Route::middleware('rol:directivo,maestra')->group(function () {
        Volt::route('cursos', 'cursos.index')->name('cursos.index');
        Volt::route('cursos/{curso}', 'cursos.show')->name('cursos.show');
        Volt::route('cursos/{curso}/importar', 'cursos.importar')->name('cursos.importar');
        Volt::route('cursos/{curso}/historial', 'cursos.historial')->name('cursos.historial');
        Volt::route('cursos/{curso}/promover', 'cursos.promover')->name('cursos.promover');
        Volt::route('cursos/{curso}/generar', 'cursos.generar')->name('cursos.generar');
        Route::get('cursos/{curso}/vista-previa', VistaPreviaController::class)->name('cursos.vista-previa');
        Route::get('generaciones/{generacion}/descargar', [GeneracionController::class, 'descargar'])->name('generaciones.descargar');

        // Diseños y editor visual
        Volt::route('cursos/{curso}/disenos', 'cursos.disenos')->name('cursos.disenos');
        Route::get('cursos/{curso}/disenos/{sexo}/{variante}', [EditorController::class, 'show'])->name('editor.show');
        Route::get('cursos/{curso}/editor/alumno/{alumno}', [EditorController::class, 'alumno'])->name('editor.alumno');
        Route::get('cursos/{curso}/editor/grupo/{sexo}', [EditorController::class, 'grupo'])->name('editor.grupo');
        Route::post('cursos/{curso}/editor/vista-previa', [EditorController::class, 'vistaPrevia'])->name('editor.vista-previa');
        Route::put('temas/{tema}/borrador', [EditorController::class, 'borrador'])->name('editor.borrador');
        Route::post('temas/{tema}/guardar', [EditorController::class, 'guardar'])->name('editor.guardar');

        // Cobros y gastos del curso
        Volt::route('cobros', 'cobros.index')->name('cobros.index');
        Volt::route('cursos/{curso}/cobros', 'cobros.curso')->name('cursos.cobros');
        Volt::route('cursos/{curso}/cobros/concepto/{concepto}', 'cobros.concepto')->whereNumber('concepto')->name('cursos.cobros.concepto');
        Volt::route('cursos/{curso}/cobros/alumno/{alumno}', 'cobros.alumno')->whereNumber('alumno')->name('cursos.cobros.alumno');
        Route::get('cursos/{curso}/cobros/morosos.xlsx', [CobrosExportController::class, 'morosos'])->name('cursos.cobros.morosos');

        // Biblioteca de imágenes
        Volt::route('biblioteca', 'biblioteca')->name('biblioteca');
        Route::get('biblioteca/imagenes', [BibliotecaController::class, 'index'])->name('biblioteca.json');
        Route::post('biblioteca/imagenes', [BibliotecaController::class, 'store'])->name('biblioteca.subir');
    });

    Route::redirect('settings', 'settings/profile');
    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
