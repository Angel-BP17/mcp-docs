<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ModoGuardado;
use App\Exceptions\SsotDocumentNotFoundException;
use App\Exceptions\SsotPathException;
use App\Http\Requests\ArchivoContexto\MoverArchivoRequest;
use App\Http\Requests\ArchivoContexto\StoreArchivoContextoRequest;
use App\Http\Requests\ArchivoContexto\UpdateArchivoContextoRequest;
use App\Models\Proyecto;
use App\Services\SsotStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ArchivoContextoController extends Controller
{
    public function __construct(
        private readonly SsotStorageService $storage,
    ) {}

    /**
     * Lista archivos Markdown de los proyectos accesibles para el usuario autenticado.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        if ($user->isAdmin()) {
            $this->storage->syncDiskProjectsToDatabase($user->id);
        }

        $proyectoFiltro = trim($request->string('proyecto')->toString());
        $carpetaFiltro = trim($request->string('carpeta')->toString());
        $consulta = trim($request->string('consulta')->toString());

        $proyectos = Proyecto::query()
            ->accessibleBy($user)
            ->orderBy('nombre')
            ->orderBy('id')
            ->get()
            ->all();

        $allowedSlugs = [];
        $projectNamesBySlug = [];
        $canEditBySlug = [];
        $carpetasPorProyecto = [];

        foreach ($proyectos as $proj) {
            $allowedSlugs[] = $proj->slug;
            $projectNamesBySlug[$proj->slug] = $proj->nombre;
            $canEditBySlug[$proj->slug] = $user->can('update', $proj);
            $carpetasPorProyecto[$proj->slug] = $this->storage->listFolders($proj->slug);
        }

        $carpetasDisponibles = $proyectoFiltro !== '' && isset($carpetasPorProyecto[$proyectoFiltro])
            ? $carpetasPorProyecto[$proyectoFiltro]
            : [];

        if ($carpetaFiltro !== '' && $carpetaFiltro !== '__root__' && ! in_array($carpetaFiltro, $carpetasDisponibles, true)) {
            $carpetaFiltro = '';
        }

        $tree = $user->isAdmin()
            ? $this->storage->listProjectsAndDocs($proyectoFiltro !== '' ? $proyectoFiltro : null)
            : $this->storage->listProjectsAndDocs(
                proyectoFiltro: $proyectoFiltro !== '' ? $proyectoFiltro : null,
                allowedProjects: $allowedSlugs,
            );

        $archivos = [];

        foreach ($tree['proyectos'] as $projItem) {
            foreach ($projItem['documentos'] as $doc) {
                $docFolder = $doc['carpeta'] ?? '';

                if ($carpetaFiltro === '__root__' && $docFolder !== '') {
                    continue;
                }

                if (
                    $carpetaFiltro !== ''
                    && $carpetaFiltro !== '__root__'
                    && $docFolder !== $carpetaFiltro
                    && ! str_starts_with($docFolder, "{$carpetaFiltro}/")
                ) {
                    continue;
                }

                $archivos[] = [
                    'proyecto_slug' => $projItem['proyecto'],
                    'proyecto_nombre' => $projectNamesBySlug[$projItem['proyecto']] ?? $projItem['proyecto'],
                    'puede_editar' => $canEditBySlug[$projItem['proyecto']] ?? false,
                    ...$doc,
                ];
            }
        }

        $coincidencias = null;

        if ($consulta !== '') {
            try {
                $searchResult = $this->storage->searchInDocs(
                    consulta: $consulta,
                    esRegex: false,
                    proyectoFiltro: $proyectoFiltro !== '' ? $proyectoFiltro : null,
                    sensibleMayusculas: false,
                    limite: 100,
                    allowedProjects: $user->isAdmin() ? null : $allowedSlugs,
                );
                $coincidencias = $searchResult['coincidencias'];
            } catch (SsotPathException|InvalidArgumentException) {
                $coincidencias = [];
            }
        }

        return Inertia::render('Archivos/Index', [
            'archivos' => $archivos,
            'proyectos' => array_map(static fn (Proyecto $p): array => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'slug' => $p->slug,
            ], $proyectos),
            'carpetasDisponibles' => $carpetasDisponibles,
            'carpetasPorProyecto' => $carpetasPorProyecto,
            'coincidencias' => $coincidencias,
            'filters' => [
                'proyecto' => $proyectoFiltro,
                'carpeta' => $carpetaFiltro,
                'consulta' => $consulta,
            ],
        ]);
    }

    /**
     * Muestra el editor para crear un nuevo archivo Markdown en un proyecto accesible.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        if ($user->isAdmin()) {
            $this->storage->syncDiskProjectsToDatabase($user->id);
        }

        $proyectos = Proyecto::query()
            ->accessibleBy($user)
            ->orderBy('nombre')
            ->orderBy('id')
            ->get(['id', 'nombre', 'slug'])
            ->all();

        $requestedProject = $request->string('proyecto')->toString();
        $allowedSlugs = array_map(static fn (Proyecto $p): string => $p->slug, $proyectos);
        $selected = in_array($requestedProject, $allowedSlugs, true)
            ? $requestedProject
            : ($proyectos[0]->slug ?? '');

        $rawCarpeta = trim($request->string('carpeta')->toString());

        try {
            $carpetaSeleccionada = $rawCarpeta !== '' ? $this->storage->sanitizeFolderPath($rawCarpeta) : '';
        } catch (SsotPathException) {
            $carpetaSeleccionada = '';
        }

        $carpetasPorProyecto = [];

        foreach ($proyectos as $proj) {
            $carpetasPorProyecto[$proj->slug] = $this->storage->listFolders($proj->slug);
        }

        $volverUrl = $requestedProject !== '' && in_array($requestedProject, $allowedSlugs, true)
            ? route('proyectos.show', [
                'proyecto' => $requestedProject,
                ...($carpetaSeleccionada !== '' ? ['carpeta' => $carpetaSeleccionada] : []),
            ])
            : route('archivos.index');

        return Inertia::render('Archivos/Form', [
            'modoEdicion' => false,
            'proyectos' => $proyectos,
            'proyectoSeleccionado' => $selected,
            'carpetaSeleccionada' => $carpetaSeleccionada,
            'carpetasPorProyecto' => $carpetasPorProyecto,
            'volverUrl' => $volverUrl,
            'documento' => null,
        ]);
    }

    /**
     * Guarda un nuevo archivo .md validando que el usuario tenga acceso al proyecto destino.
     */
    public function store(StoreArchivoContextoRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $validated = $request->validated();
        $proyecto = Proyecto::query()
            ->accessibleBy($user)
            ->where('slug', $validated['proyecto_slug'])
            ->first();

        abort_if($proyecto === null, 404);

        $modo = ModoGuardado::from($validated['modo']);

        try {
            $saved = $this->storage->saveDocument(
                proyecto: $proyecto->slug,
                archivo: $validated['archivo'],
                contenido: $validated['contenido'],
                modo: $modo,
                mensajeCommit: $validated['mensaje_commit'] ?? null,
            );
        } catch (SsotPathException|InvalidArgumentException $exception) {
            return back()->withErrors(['archivo' => $exception->getMessage()])->withInput();
        }

        return redirect()
            ->route('archivos.show', [
                'proyecto' => $saved['proyecto'],
                'archivo' => $saved['archivo'],
            ])
            ->with('success', "Archivo '{$saved['archivo']}' guardado correctamente.");
    }

    /**
     * Visualiza el archivo Markdown solo si el usuario tiene acceso al proyecto.
     */
    public function show(Request $request, Proyecto $proyecto, string $archivo): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('view', $proyecto), 404);

        try {
            $documento = $this->storage->readDocument($proyecto->slug, $archivo);
        } catch (SsotDocumentNotFoundException|SsotPathException $exception) {
            abort(404, $exception->getMessage());
        }

        return Inertia::render('Archivos/Show', [
            'proyecto' => [
                'id' => $proyecto->id,
                'nombre' => $proyecto->nombre,
                'slug' => $proyecto->slug,
                'puede_editar' => $user->can('update', $proyecto),
            ],
            'documento' => $documento,
            'carpetas' => $this->storage->listFolders($proyecto->slug),
            'historial' => $this->storage->getDocumentHistory($proyecto->slug, $archivo, 25),
            'git_enabled' => (bool) config('ssot.git.enabled', false),
        ]);
    }

    /**
     * Devuelve el diff y contenido de una revisión Git concreta del documento.
     */
    public function revision(Request $request, Proyecto $proyecto, string $archivo, string $commit): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('view', $proyecto), 404);

        try {
            $revision = $this->storage->getDocumentRevision($proyecto->slug, $archivo, $commit);
        } catch (SsotDocumentNotFoundException|SsotPathException $exception) {
            abort(404, $exception->getMessage());
        }

        return response()->json($revision);
    }

    /**
     * Restaura un documento Markdown a una revisión Git anterior.
     */
    public function restore(Request $request, Proyecto $proyecto, string $archivo, string $commit): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 403);

        try {
            $saved = $this->storage->restoreDocumentRevision($proyecto->slug, $archivo, $commit);
        } catch (SsotDocumentNotFoundException|SsotPathException $exception) {
            abort(404, $exception->getMessage());
        }

        return redirect()
            ->route('archivos.show', [
                'proyecto' => $proyecto->slug,
                'archivo' => $saved['archivo'],
            ])
            ->with('success', "Archivo '{$saved['archivo']}' restaurado correctamente.");
    }

    /**
     * Muestra el editor Markdown para modificar un archivo accesible.
     */
    public function edit(Request $request, Proyecto $proyecto, string $archivo): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        try {
            $documento = $this->storage->readDocument($proyecto->slug, $archivo);
        } catch (SsotDocumentNotFoundException|SsotPathException $exception) {
            abort(404, $exception->getMessage());
        }

        $proyectos = Proyecto::query()
            ->accessibleBy($user)
            ->orderBy('nombre')
            ->orderBy('id')
            ->get(['id', 'nombre', 'slug'])
            ->all();

        return Inertia::render('Archivos/Form', [
            'modoEdicion' => true,
            'proyectos' => $proyectos,
            'proyectoSeleccionado' => $proyecto->slug,
            'carpetaSeleccionada' => $documento['carpeta'] ?? '',
            'carpetasPorProyecto' => [
                $proyecto->slug => $this->storage->listFolders($proyecto->slug),
            ],
            'documento' => $documento,
        ]);
    }

    /**
     * Mueve un archivo Markdown hacia otra carpeta dentro del mismo proyecto.
     */
    public function move(MoverArchivoRequest $request, Proyecto $proyecto, string $archivo): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        $validated = $request->validated();

        try {
            $moved = $this->storage->moveDocument(
                proyecto: $proyecto->slug,
                archivo: $archivo,
                carpetaDestino: $validated['carpeta_destino'] ?? '',
            );
        } catch (SsotPathException|SsotDocumentNotFoundException $exception) {
            return back()->withErrors(['carpeta_destino' => $exception->getMessage()]);
        }

        $destinoLabel = $moved['carpeta'] ?? 'Raíz del proyecto';

        if ($request->boolean('redirect_to_file')) {
            return redirect()
                ->route('archivos.show', [
                    'proyecto' => $proyecto->slug,
                    'archivo' => $moved['archivo'],
                ])
                ->with('success', "Archivo movido a '{$destinoLabel}'.");
        }

        return back()->with('success', "Archivo movido a '{$destinoLabel}'.");
    }

    /**
     * Actualiza o renombra un archivo .md verificando acceso al proyecto.
     */
    public function update(UpdateArchivoContextoRequest $request, Proyecto $proyecto, string $archivo): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        $validated = $request->validated();
        $modo = ModoGuardado::from($validated['modo']);

        try {
            $updated = $this->storage->updateOrRenameDocument(
                proyecto: $proyecto->slug,
                archivoActual: $archivo,
                nuevoArchivo: $validated['nuevo_archivo'],
                contenido: $validated['contenido'],
                modo: $modo,
                mensajeCommit: $validated['mensaje_commit'] ?? null,
            );
        } catch (SsotPathException|SsotDocumentNotFoundException|InvalidArgumentException $exception) {
            return back()->withErrors(['nuevo_archivo' => $exception->getMessage()])->withInput();
        }

        return redirect()
            ->route('archivos.show', [
                'proyecto' => $proyecto->slug,
                'archivo' => $updated['archivo'],
            ])
            ->with('success', "Archivo '{$updated['archivo']}' actualizado correctamente.");
    }

    /**
     * Elimina un archivo Markdown verificando acceso al proyecto.
     */
    public function destroy(Request $request, Proyecto $proyecto, string $archivo): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        try {
            $deleted = $this->storage->deleteDocument($proyecto->slug, $archivo, 'eliminado desde panel web');
        } catch (SsotDocumentNotFoundException|SsotPathException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('proyectos.show', $proyecto)
            ->with('success', "El archivo '{$deleted['archivo']}' fue eliminado del proyecto '{$proyecto->nombre}'.");
    }
}
