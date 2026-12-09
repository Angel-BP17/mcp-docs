<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\SsotDocumentNotFoundException;
use App\Exceptions\SsotPathException;
use App\Http\Requests\Carpeta\CrearCarpetaRequest;
use App\Http\Requests\Carpeta\MoverCarpetaRequest;
use App\Models\Proyecto;
use App\Services\SsotStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CarpetaController extends Controller
{
    public function __construct(
        private readonly SsotStorageService $storage,
    ) {}

    /**
     * Crea una nueva carpeta dentro de un proyecto SSOT.
     */
    public function store(CrearCarpetaRequest $request, Proyecto $proyecto): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        $validated = $request->validated();

        try {
            $result = $this->storage->createFolder(
                proyecto: $proyecto->slug,
                carpeta: $validated['nombre'],
            );
        } catch (SsotPathException $exception) {
            return back()->withErrors(['nombre' => $exception->getMessage()])->withInput();
        }

        return redirect()
            ->route('proyectos.show', [
                'proyecto' => $proyecto->slug,
                'carpeta' => $result['carpeta'],
            ])
            ->with('success', "Carpeta '{$result['carpeta']}' creada correctamente.");
    }

    /**
     * Renombra o mueve una carpeta completa dentro de un proyecto SSOT.
     */
    public function update(MoverCarpetaRequest $request, Proyecto $proyecto, string $carpeta): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        $validated = $request->validated();

        try {
            $result = $this->storage->renameFolder(
                proyecto: $proyecto->slug,
                carpeta: $carpeta,
                nuevaRuta: $validated['nuevo_nombre'],
            );
        } catch (SsotPathException|SsotDocumentNotFoundException $exception) {
            return back()->withErrors(['nuevo_nombre' => $exception->getMessage()])->withInput();
        }

        return redirect()
            ->route('proyectos.show', [
                'proyecto' => $proyecto->slug,
                'carpeta' => $result['carpeta'],
            ])
            ->with('success', "Carpeta movida a '{$result['carpeta']}' ({$result['archivos_movidos']} archivo(s)).");
    }

    /**
     * Elimina una carpeta completa y sus documentos dentro de un proyecto SSOT.
     */
    public function destroy(Request $request, Proyecto $proyecto, string $carpeta): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('update', $proyecto), 404);

        try {
            $result = $this->storage->deleteFolder($proyecto->slug, $carpeta);
        } catch (SsotPathException|SsotDocumentNotFoundException $exception) {
            return back()->withErrors(['carpeta' => $exception->getMessage()]);
        }

        $existingFolders = $this->storage->listFolders($proyecto->slug);
        $parent = str_contains($result['carpeta'], '/') ? dirname($result['carpeta']) : '';
        $params = ['proyecto' => $proyecto->slug];

        while ($parent !== '' && $parent !== '.') {
            if (in_array($parent, $existingFolders, true)) {
                $params['carpeta'] = $parent;
                break;
            }

            $parent = str_contains($parent, '/') ? dirname($parent) : '';
        }

        return redirect()
            ->route('proyectos.show', $params)
            ->with('success', "Carpeta '{$result['carpeta']}' eliminada ({$result['archivos_eliminados']} archivo(s)).");
    }
}
