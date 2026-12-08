<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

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

#[Name('listar-proyectos-y-docs')]
#[Title('Listar Proyectos y Documentos SSOT')]
#[Description('Lista los proyectos accesibles para el usuario autenticado en el repositorio SSOT y sus archivos Markdown (.md) con tamaño, fecha de modificación y URI de recurso. Permite filtrar opcionalmente por un proyecto.')]
#[IsReadOnly(true)]
#[IsDestructive(false)]
#[IsIdempotent(true)]
#[IsOpenWorld(false)]
class ListarProyectosYDocsTool extends Tool
{
    /**
     * Ejecuta el listado de proyectos y documentos Markdown accesibles.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para listar proyectos SSOT.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['nullable', 'string', 'max:64'],
            ],
            [
                'proyecto.string' => 'El filtro "proyecto" debe ser una cadena de texto.',
                'proyecto.max' => 'El filtro "proyecto" no debe exceder 64 caracteres.',
            ]
        );

        try {
            $allowedProjects = $access->allowedProjectSlugs($user);
            $resultado = $storage->listProjectsAndDocs($validated['proyecto'] ?? null, $allowedProjects);

            return Response::structured($resultado);
        } catch (SsotPathException $exception) {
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
                ->description('Opcional. Identificador de la carpeta del proyecto para filtrar el resultado (ej. "ecommerce-core").'),
        ];
    }
}
