<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\ModoGuardado;
use App\Exceptions\SsotPathException;
use App\Models\User;
use App\Services\SsotAccessService;
use App\Services\SsotStorageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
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

#[Name('guardar-documento')]
#[Title('Guardar Documento Markdown SSOT')]
#[Description('Crea o actualiza un documento Markdown (.md) dentro de un proyecto SSOT en modo "reemplazar" o "anexar", sanitizando nombres de carpetas/archivos y ejecutando la sincronización automática con Git.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class GuardarDocumentoTool extends Tool
{
    /**
     * Crea o modifica un archivo Markdown verificando pertenencia o creando el proyecto para el usuario.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para guardar documentos SSOT.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:100'],
                'archivo' => ['required', 'string', 'max:120'],
                'contenido' => ['required', 'string'],
                'modo' => ['nullable', 'string', 'in:reemplazar,anexar'],
                'mensaje_commit' => ['nullable', 'string', 'max:180'],
            ],
            [
                'proyecto.required' => 'Debes especificar el nombre del proyecto donde guardar el documento.',
                'archivo.required' => 'Debes especificar el nombre del archivo Markdown (ej. "api-contratos.md").',
                'contenido.required' => 'Debes proporcionar el contenido Markdown a guardar.',
                'modo.in' => 'El parámetro "modo" solo acepta los valores "reemplazar" o "anexar".',
            ]
        );

        $modo = ModoGuardado::from($validated['modo'] ?? ModoGuardado::Reemplazar->value);

        try {
            $safeProject = $storage->sanitizeProjectName($validated['proyecto']);

            if (! $access->authorizeOrClaimProject($user, $safeProject)) {
                return Response::error("No tienes permiso para modificar documentos en el proyecto '{$safeProject}'.");
            }

            $resultado = $storage->saveDocument(
                proyecto: $safeProject,
                archivo: $validated['archivo'],
                contenido: $validated['contenido'],
                modo: $modo,
                mensajeCommit: $validated['mensaje_commit'] ?? null,
            );

            return Response::structured($resultado);
        } catch (SsotPathException|InvalidArgumentException $exception) {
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
                ->description('Nombre del proyecto (se sanitizará a formato seguro kebab-case, ej. "ecommerce-core").')
                ->required(),

            'archivo' => $schema->string()
                ->description('Nombre del archivo Markdown (ej. "api-contratos.md", "modelos-datos.md").')
                ->required(),

            'contenido' => $schema->string()
                ->description('Contenido Markdown completo a escribir o bloque a anexar al final del documento.')
                ->required(),

            'modo' => $schema->string()
                ->enum(['reemplazar', 'anexar'])
                ->description('Modo de escritura: "reemplazar" sobrescribe el documento; "anexar" añade el contenido al final.')
                ->default('reemplazar'),

            'mensaje_commit' => $schema->string()
                ->description('Opcional. Detalle adicional para el mensaje de commit en Git (ej. "añadir endpoint POST /v1/checkout").'),
        ];
    }
}
