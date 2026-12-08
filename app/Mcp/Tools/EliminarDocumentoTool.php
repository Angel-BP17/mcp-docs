<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Exceptions\SsotDocumentNotFoundException;
use App\Exceptions\SsotPathException;
use App\Models\User;
use App\Services\SsotAccessService;
use App\Services\SsotStorageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('eliminar-documento')]
#[Title('Eliminar Documento Markdown SSOT')]
#[Description('Elimina un archivo Markdown (.md) obsoleto de un proyecto SSOT accesible y versiona el cambio automáticamente en Git.')]
#[IsReadOnly(false)]
#[IsDestructive(true)]
#[IsIdempotent(true)]
#[IsOpenWorld(false)]
class EliminarDocumentoTool extends Tool
{
    /**
     * Elimina el archivo Markdown indicado verificando pertenencia al proyecto.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para eliminar documentos SSOT.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'archivo' => ['required', 'string', 'max:120'],
                'motivo' => ['nullable', 'string', 'max:180'],
            ],
            [
                'proyecto.required' => 'Debes indicar el proyecto del cual deseas eliminar el documento.',
                'archivo.required' => 'Debes indicar el nombre del archivo Markdown obsoleto a eliminar.',
            ]
        );

        try {
            $safeProject = $storage->normalizeProjectIdentifier($validated['proyecto']);

            if (! $access->canAccessProject($user, $safeProject)) {
                return Response::error("No existe el proyecto '{$safeProject}' o no tienes permiso para eliminar documentos en él.");
            }

            $resultado = $storage->deleteDocument(
                proyecto: $safeProject,
                archivo: $validated['archivo'],
                motivo: $validated['motivo'] ?? null,
            );

            return Response::structured($resultado);
        } catch (SsotPathException|SsotDocumentNotFoundException $exception) {
            return Response::error($exception->getMessage());
        }
    }

    /**
     * Define el esquema de entrada de la herramienta.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'proyecto' => $schema->string()
                ->description('Identificador del proyecto en el repositorio SSOT (ej. "ecommerce-core").')
                ->required(),

            'archivo' => $schema->string()
                ->description('Nombre del archivo Markdown a eliminar (ej. "api-legacy.md").')
                ->required(),

            'motivo' => $schema->string()
                ->description('Opcional. Motivo de eliminación que quedará registrado en el commit de Git.'),
        ];
    }
}
