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

#[Name('restaurar-documento')]
#[Title('Restaurar Versión de Documento SSOT')]
#[Description('Restaura el contenido de un documento Markdown (.md) al estado de un commit Git anterior y registra un nuevo commit de restauración.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class RestaurarDocumentoTool extends Tool
{
    /**
     * Restaura un archivo Markdown a una revisión previa en Git.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para restaurar versiones de documentos.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'archivo' => ['required', 'string', 'max:120'],
                'commit' => ['required', 'string', 'regex:/^[a-fA-F0-9]{4,40}$/'],
            ],
            [
                'proyecto.required' => 'Debes indicar el proyecto del documento.',
                'archivo.required' => 'Debes indicar el nombre del archivo Markdown.',
                'commit.required' => 'Debes indicar el hash del commit al que deseas restaurar.',
                'commit.regex' => 'El hash del commit debe tener entre 4 y 40 caracteres hexadecimales.',
            ]
        );

        try {
            $safeProject = $storage->normalizeProjectIdentifier($validated['proyecto']);

            if (! $access->canAccessProject($user, $safeProject)) {
                return Response::error("No existe el proyecto '{$safeProject}' o no tienes permiso para modificarlo.");
            }

            $resultado = $storage->restoreDocumentRevision(
                proyecto: $safeProject,
                archivo: $validated['archivo'],
                commitHash: $validated['commit'],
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
                ->description('Identificador del proyecto SSOT (ej. "ecommerce-core").')
                ->required(),

            'archivo' => $schema->string()
                ->description('Nombre del archivo Markdown a restaurar (ej. "api-contratos.md").')
                ->required(),

            'commit' => $schema->string()
                ->description('Hash corto o completo del commit de Git que se desea restaurar.')
                ->required(),
        ];
    }
}
