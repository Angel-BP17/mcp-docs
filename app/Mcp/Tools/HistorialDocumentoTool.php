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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('historial-documento')]
#[Title('Historial y Diffs de Documento SSOT')]
#[Description('Consulta el historial de commits Git de un archivo Markdown (.md) o inspecciona el diff y contenido de una revisión concreta.')]
#[IsReadOnly(true)]
#[IsIdempotent(true)]
#[IsOpenWorld(false)]
class HistorialDocumentoTool extends Tool
{
    /**
     * Lista el historial de versiones de un documento o devuelve una revisión específica.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para consultar el historial de documentos.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'archivo' => ['required', 'string', 'max:120'],
                'limite' => ['nullable', 'integer', 'min:1', 'max:50'],
                'commit' => ['nullable', 'string', 'regex:/^[a-fA-F0-9]{4,40}$/'],
            ],
            [
                'proyecto.required' => 'Debes indicar el proyecto del documento.',
                'archivo.required' => 'Debes indicar el nombre del archivo Markdown.',
                'commit.regex' => 'El hash del commit debe tener entre 4 y 40 caracteres hexadecimales.',
            ]
        );

        try {
            $safeProject = $storage->normalizeProjectIdentifier($validated['proyecto']);

            if (! $access->canAccessProject($user, $safeProject)) {
                return Response::error("No existe el proyecto '{$safeProject}' o no tienes permiso para consultarlo.");
            }

            if (! empty($validated['commit'])) {
                $revision = $storage->getDocumentRevision($safeProject, $validated['archivo'], $validated['commit']);

                return Response::structured([
                    'proyecto' => $safeProject,
                    'archivo' => $validated['archivo'],
                    'revision' => $revision,
                ]);
            }

            $historial = $storage->getDocumentHistory(
                proyecto: $safeProject,
                archivo: $validated['archivo'],
                limit: (int) ($validated['limite'] ?? 10),
            );

            return Response::structured([
                'proyecto' => $safeProject,
                'archivo' => $validated['archivo'],
                'git_enabled' => (bool) config('ssot.git.enabled', false),
                'total_commits' => count($historial),
                'commits' => $historial,
            ]);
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
                ->description('Nombre del archivo Markdown (ej. "api-contratos.md").')
                ->required(),

            'limite' => $schema->integer()
                ->description('Número máximo de commits a listar (entre 1 y 50, por defecto 10).')
                ->default(10),

            'commit' => $schema->string()
                ->description('Opcional. Hash de commit específico para inspeccionar su diff y contenido completo.'),
        ];
    }
}
