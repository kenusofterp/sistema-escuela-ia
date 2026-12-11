<?php

namespace App\Policies;

use App\Models\Curso;
use App\Models\User;

class CursoPolicy
{
    public function before(User $user): ?bool
    {
        return $user->esSuperadmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Alta, edición y borrado de cursos: solo el directivo. */
    public function create(User $user): bool
    {
        return $user->esDirectivo();
    }

    public function view(User $user, Curso $curso): bool
    {
        if ($curso->escuela_id !== $user->escuela_id) {
            return false;
        }

        return $user->esDirectivo() || $curso->user_id === $user->id;
    }

    /**
     * Trabajar dentro del curso (alumnos, fotos, diseños, borrar PDF): solo la
     * maestra a cargo, con el curso sin archivar y el año sin cerrar. El
     * directivo mira e imprime, pero el contenido del curso es de la maestra.
     */
    public function gestionar(User $user, Curso $curso): bool
    {
        return $this->view($user, $curso) && $curso->user_id === $user->id
            && $curso->archivado_at === null && $curso->cerrado_at === null;
    }

    /** Generar PDF: la maestra y el directivo, también con el año cerrado (reimprimir no cambia nada). */
    public function generar(User $user, Curso $curso): bool
    {
        return $this->view($user, $curso) && $curso->archivado_at === null;
    }

    /**
     * Cargar cobros, pagos y gastos: solo la maestra a cargo, con el curso sin archivar y el año sin cerrar.
     * El directivo los ve (view) pero no los toca: la plata es de cada curso.
     */
    public function gestionarCobros(User $user, Curso $curso): bool
    {
        return $this->view($user, $curso) && $curso->user_id === $user->id
            && $curso->archivado_at === null && $curso->cerrado_at === null;
    }

    /** Cerrar el año lectivo del curso: la maestra a cargo, o el directivo (no borra nada). */
    public function cerrar(User $user, Curso $curso): bool
    {
        return ($this->gestionar($user, $curso) || $this->update($user, $curso))
            && $curso->archivado_at === null && $curso->cerrado_at === null;
    }

    /**
     * Archivar (a los 60 días se borran las fotos y los PDF): solo la maestra
     * a cargo, y con el año ya cerrado.
     */
    public function archivar(User $user, Curso $curso): bool
    {
        return $this->view($user, $curso) && $curso->user_id === $user->id
            && $curso->cerrado_at !== null && $curso->archivado_at === null;
    }

    public function desarchivar(User $user, Curso $curso): bool
    {
        return $this->view($user, $curso) && $curso->user_id === $user->id && $curso->archivado_at !== null;
    }

    /** Reabrir un año cerrado: solo el directivo (por si hubo que corregir algo). */
    public function reabrir(User $user, Curso $curso): bool
    {
        return $this->update($user, $curso) && $curso->cerrado_at !== null && $curso->archivado_at === null;
    }

    /** Copiar sus diseños a otro curso. No da acceso al curso: ni alumnos, ni fotos, ni PDF. */
    public function copiarDisenos(User $user, Curso $curso): bool
    {
        return $this->view($user, $curso)
            || ($curso->escuela_id === $user->escuela_id && $curso->permite_copiar_disenos);
    }

    public function update(User $user, Curso $curso): bool
    {
        return $user->esDirectivo() && $curso->escuela_id === $user->escuela_id;
    }

    /** Borrar un curso: el directivo, y solo si no tiene alumnos (los alumnos y sus fotos son de la maestra). */
    public function delete(User $user, Curso $curso): bool
    {
        return $this->update($user, $curso) && ! $curso->inscripciones()->exists();
    }
}
