<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SsotAccessService
{
    /**
     * Devuelve los slugs de proyectos accesibles para el usuario, o null si es administrador.
     *
     * @return list<string>|null
     */
    public function allowedProjectSlugs(User $user): ?array
    {
        if ($user->isAdmin()) {
            return null;
        }

        return Proyecto::query()
            ->accessibleBy($user)
            ->pluck('slug')
            ->all();
    }

    /**
     * Verifica si el usuario tiene permiso para leer o modificar documentos del proyecto indicado.
     */
    public function canAccessProject(User $user, string $proyectoSlug): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $proyecto = Proyecto::query()
            ->whereRaw('LOWER(slug) = ?', [Str::lower(trim($proyectoSlug))])
            ->first();

        if ($proyecto === null) {
            return false;
        }

        return $proyecto->isAccessibleBy($user);
    }

    /**
     * Autoriza guardar en un proyecto existente o registra la propiedad al crear uno nuevo vía MCP.
     */
    public function authorizeOrClaimProject(User $user, string $safeSlug): bool
    {
        $proyecto = Proyecto::query()
            ->whereRaw('LOWER(slug) = ?', [Str::lower($safeSlug)])
            ->first();

        if ($proyecto !== null) {
            return $proyecto->isAccessibleBy($user);
        }

        $disk = (string) config('ssot.disk', 'ssot');
        $diskPath = rtrim(Storage::disk($disk)->path($safeSlug), '/\\');

        if (is_dir($diskPath) && ! $user->isAdmin()) {
            return false;
        }

        Proyecto::query()->create([
            'nombre' => Str::headline($safeSlug),
            'slug' => $safeSlug,
            'descripcion' => 'Proyecto inicializado mediante servidor MCP.',
            'created_by' => $user->id,
        ]);

        return true;
    }
}
