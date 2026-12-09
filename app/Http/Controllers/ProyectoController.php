<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\SsotPathException;
use App\Http\Requests\Proyecto\StoreProyectoRequest;
use App\Http\Requests\Proyecto\UpdateProyectoRequest;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\SsotStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProyectoController extends Controller
{
    public function __construct(
        private readonly SsotStorageService $storage,
    ) {}

    /**
     * Lista los proyectos accesibles para el usuario autenticado.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        if ($user->isAdmin()) {
            $this->storage->syncDiskProjectsToDatabase($user->id);
        }

        $search = trim($request->string('buscar')->toString());

        $proyectosQuery = Proyecto::query()
            ->accessibleBy($user)
            ->with('creador:id,name,email')
            ->withCount('miembros')
            ->when($search !== '', static function ($query) use ($search): void {
                $query->where(static function ($subQuery) use ($search): void {
                    $subQuery->where('nombre', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('stack', 'like', "%{$search}%");
                });
            })
            ->orderBy('nombre')
            ->orderBy('id')
            ->get();

        $allowedSlugs = $proyectosQuery->pluck('slug')->all();
        $diskTree = $user->isAdmin()
            ? $this->storage->listProjectsAndDocs()
            : $this->storage->listProjectsAndDocs(allowedProjects: $allowedSlugs);

        $docsByProject = [];

        foreach ($diskTree['proyectos'] as $item) {
            $docsByProject[$item['proyecto']] = $item;
        }

        $proyectos = $proyectosQuery
            ->map(static function (Proyecto $proyecto) use ($docsByProject): array {
                $diskInfo = $docsByProject[$proyecto->slug] ?? null;

                return [
                    'id' => $proyecto->id,
                    'nombre' => $proyecto->nombre,
                    'slug' => $proyecto->slug,
                    'descripcion' => $proyecto->descripcion,
                    'stack' => $proyecto->stack,
                    'creador' => $proyecto->creador?->name,
                    'miembros_count' => $proyecto->miembros_count,
                    'total_documentos' => $diskInfo['total_documentos'] ?? 0,
                    'created_at' => $proyecto->created_at?->toIso8601String(),
                    'updated_at' => $proyecto->updated_at?->toIso8601String(),
                ];
            })
            ->all();

        return Inertia::render('Proyectos/Index', [
            'proyectos' => $proyectos,
            'filters' => [
                'buscar' => $search,
            ],
        ]);
    }

    /**
     * Muestra el formulario de creación de un proyecto SSOT.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Proyectos/Form', [
            'proyecto' => null,
            'usuariosDisponibles' => $this->selectableUsers($request->user()),
            'puedeGestionarMiembros' => true,
        ]);
    }

    /**
     * Crea un proyecto asignando su propietario y miembros iniciales.
     */
    public function store(StoreProyectoRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $validated = $request->validated();

        try {
            $safeSlug = $this->storage->ensureProjectDirectory($validated['slug']);
        } catch (SsotPathException $exception) {
            return back()->withErrors(['slug' => $exception->getMessage()])->withInput();
        }

        $proyecto = Proyecto::query()->create([
            'nombre' => $validated['nombre'],
            'slug' => $safeSlug,
            'descripcion' => $validated['descripcion'] ?? null,
            'stack' => $validated['stack'] ?? null,
            'created_by' => $user->id,
        ]);

        if (isset($validated['miembros_ids'])) {
            $miembros = array_values(array_diff(
                array_map('intval', $validated['miembros_ids']),
                [$user->id]
            ));
            $proyecto->miembros()->sync($miembros);
        }

        if ((bool) ($validated['inicializar_plantillas'] ?? false)) {
            $this->storage->initializeBaseDocuments($proyecto);
        }

        return redirect()
            ->route('proyectos.show', $proyecto)
            ->with('success', "Proyecto '{$proyecto->nombre}' creado correctamente.");
    }

    /**
     * Muestra el detalle del proyecto si el usuario tiene acceso a él.
     */
    public function show(Request $request, Proyecto $proyecto): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('view', $proyecto), 404);

        $proyecto->load('creador:id,name', 'miembros:id,name,email');

        $this->storage->ensureProjectDirectory($proyecto->slug);
        $listado = $this->storage->listProjectsAndDocs($proyecto->slug);
        $documentos = $listado['proyectos'][0]['documentos'] ?? [];
        $carpetas = $this->storage->listFolders($proyecto->slug);

        $rawCarpeta = trim($request->string('carpeta')->toString());

        try {
            $carpetaActiva = $rawCarpeta !== '' ? $this->storage->normalizeFolderPath($rawCarpeta) : '';
        } catch (SsotPathException) {
            $carpetaActiva = '';
        }

        if ($carpetaActiva !== '' && ! in_array($carpetaActiva, $carpetas, true)) {
            $carpetaActiva = '';
        }

        return Inertia::render('Proyectos/Show', [
            'proyecto' => [
                'id' => $proyecto->id,
                'nombre' => $proyecto->nombre,
                'slug' => $proyecto->slug,
                'descripcion' => $proyecto->descripcion,
                'stack' => $proyecto->stack,
                'creador' => $proyecto->creador?->name,
                'miembros' => $proyecto->miembros->map(static fn (User $m): array => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'email' => $m->email,
                ])->all(),
                'puede_editar' => $user->can('update', $proyecto),
                'puede_eliminar' => $user->can('delete', $proyecto),
                'created_at' => $proyecto->created_at?->toIso8601String(),
                'updated_at' => $proyecto->updated_at?->toIso8601String(),
            ],
            'documentos' => $documentos,
            'carpetas' => $carpetas,
            'carpeta_activa' => $carpetaActiva,
        ]);
    }

    /**
     * Muestra el formulario de edición de un proyecto accesible.
     */
    public function edit(Request $request, Proyecto $proyecto): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        $puedeGestionarMiembros = $user->can('manageMembers', $proyecto);

        return Inertia::render('Proyectos/Form', [
            'proyecto' => [
                'id' => $proyecto->id,
                'nombre' => $proyecto->nombre,
                'slug' => $proyecto->slug,
                'descripcion' => $proyecto->descripcion,
                'stack' => $proyecto->stack,
                'miembros_ids' => $proyecto->miembros()->pluck('users.id')->all(),
            ],
            'usuariosDisponibles' => $puedeGestionarMiembros ? $this->selectableUsers($user, $proyecto->created_by) : [],
            'puedeGestionarMiembros' => $puedeGestionarMiembros,
        ]);
    }

    /**
     * Actualiza metadatos del proyecto, miembros (si es creador/admin) y renombra su carpeta SSOT.
     */
    public function update(UpdateProyectoRequest $request, Proyecto $proyecto): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        $validated = $request->validated();
        $oldSlug = $proyecto->slug;
        $newSlug = $validated['slug'];

        try {
            if ($oldSlug !== $newSlug) {
                $this->storage->renameProjectDirectory($oldSlug, $newSlug);
            } else {
                $this->storage->ensureProjectDirectory($newSlug);
            }
        } catch (SsotPathException $exception) {
            return back()->withErrors(['slug' => $exception->getMessage()])->withInput();
        }

        $proyecto->update([
            'nombre' => $validated['nombre'],
            'slug' => $newSlug,
            'descripcion' => $validated['descripcion'] ?? null,
            'stack' => $validated['stack'] ?? null,
        ]);

        if ($user->can('manageMembers', $proyecto) && array_key_exists('miembros_ids', $validated)) {
            $miembros = array_values(array_diff(
                array_map('intval', $validated['miembros_ids'] ?? []),
                [$proyecto->created_by]
            ));
            $proyecto->miembros()->sync($miembros);
        }

        return redirect()
            ->route('proyectos.show', $proyecto)
            ->with('success', "Proyecto '{$proyecto->nombre}' actualizado correctamente.");
    }

    /**
     * Elimina el proyecto si el usuario es creador o administrador.
     */
    public function destroy(Request $request, Proyecto $proyecto): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('view', $proyecto), 404);
        abort_unless($user->can('delete', $proyecto), 403, 'Solo el creador del proyecto o un administrador puede eliminarlo.');

        $nombre = $proyecto->nombre;
        $slug = $proyecto->slug;

        $this->storage->deleteProjectDirectory($slug);
        $proyecto->delete();

        return redirect()
            ->route('proyectos.index')
            ->with('success', "Proyecto '{$nombre}' y sus documentos asociados fueron eliminados.");
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    private function selectableUsers(?User $currentUser, ?int $ownerId = null): array
    {
        $excludeIds = array_values(array_filter([$currentUser?->id, $ownerId]));

        return User::query()
            ->when($excludeIds !== [], static fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])
            ->all();
    }
}
