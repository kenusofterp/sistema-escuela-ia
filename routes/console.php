<?php

use Illuminate\Support\Facades\Schedule;

// Privacidad: borra fotos y PDF de cursos archivados hace más de 60 días.
// Requiere el scheduler corriendo (cron "* * * * * php artisan schedule:run"
// o, en Windows, una tarea programada; ver docs/operacion.md).
Schedule::command('portadas:purgar-archivados')->dailyAt('03:00')->withoutOverlapping();
