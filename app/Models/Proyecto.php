<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProyectoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nombre', 'slug', 'descripcion', 'stack', 'created_by'])]
class Proyecto extends Model
{
    /** @use HasFactory<ProyectoFactory> */
    use HasFactory;

    protected $table = 'proyectos';

    /**
     * Utiliza el slug (nombre de carpeta en storage/app/ssot) para Route Model Binding.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Usuario creador del proyecto.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Usuarios autorizados a colaborar en este proyecto.
     *
     * @return BelongsToMany<User, $this>
     */
    public function miembros(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'proyecto_user')->withTimestamps();
    }

    /**
     * Documentos Markdown indexados en este proyecto.
     *
     * @return HasMany<Documento, $this>
     */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'proyecto_id');
    }

    /**
     * Determina si el usuario dado es administrador, propietario o miembro del proyecto.
     */
    public function isAccessibleBy(User $user): bool
    {
        if ($user->isAdmin() || $this->created_by === $user->id) {
            return true;
        }

        return $this->miembros()->where('users.id', $user->id)->exists();
    }

    /**
     * Filtra los proyectos visibles para un usuario según su rol y pertenencia.
     *
     * @param  Builder<Proyecto>  $query
     * @return Builder<Proyecto>
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(static function (Builder $subQuery) use ($user): void {
            $subQuery->where('created_by', $user->id)
                ->orWhereHas('miembros', static function (Builder $memberQuery) use ($user): void {
                    $memberQuery->where('users.id', $user->id);
                });
        });
    }
}
