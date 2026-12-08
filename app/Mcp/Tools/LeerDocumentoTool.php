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

#[Name('leer-documento')]
#[Title('Leer Documento Markdown SSOT')]
#[Description('Lee el contenido íntegro y la metadata de un archivo Markdown (.md) específico indicando el proyecto y el nombre del archivo.')]
#[IsReadOnly(true)]
#[IsDestructive(false)]
#[IsIdempotent(true)]
#[IsOpenWorld(false)]
class LeerDocumentoTool extends Tool
{
    /**
     * Ejecuta la lectura segura del documento Markdown solicitado verificando pertenencia al proyecto.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para leer documentos SSOT.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'archivo' => ['required', 'string', 'max:120'],
            ],
            [
                'proyecto.required' => 'Debes indicar el nombre del proyecto (ej. "ecommerce-core").',
                'archivo.required' => 'Debes indicar el nombre del archivo Markdown a leer (ej. "api-contratos.md").',
            ]
        );

        try {
            $safeProject = $storage->normalizeProjectIdentifier($validated['proyecto']);

            if (! $access->canAccessProject($user, $safeProject)) {
                return Response::error("No existe el proyecto '{$safeProject}' o no tienes permiso para acceder a él.");
            }

            $documento = $storage->readDocument($safeProject, $validated['archivo']);

            return Response::structured($documento);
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
                ->description('Nombre de la carpeta del proyecto en el repositorio SSOT (ej. "ecommerce-core").')
                ->required(),

            'archivo' => $schema->string()
                ->description('Nombre del archivo Markdown con o sin extensión .md (ej. "api-contratos.md" o "arquitectura").')
                ->required(),
        ];
    }
}
