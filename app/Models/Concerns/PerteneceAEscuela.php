<?php

namespace App\Models\Concerns;

use App\Models\Escuela;
use App\Models\Scopes\EscuelaScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait PerteneceAEscuela
{
    public static function bootPerteneceAEscuela(): void
    {
        static::addGlobalScope(new EscuelaScope);

        static::creating(function ($model) {
            if (empty($model->escuela_id) && Auth::hasUser() && Auth::user()->escuela_id) {
                $model->escuela_id = Auth::user()->escuela_id;
            }
        });
    }

    public function escuela(): BelongsTo
    {
        return $this->belongsTo(Escuela::class);
    }
}
