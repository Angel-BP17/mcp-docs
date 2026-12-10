<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Exceptions\SsotPathException;
use App\Models\ConsultaAgente;
use App\Models\Proyecto;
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

#[Name('preguntar-a-agente')]
#[Title('Enviar Consulta a Otro Agente')]
#[Description('Abre un hilo de consulta técnica en el chat del proyecto para preguntar a otro agente (o aplicación del stack) sobre el funcionamiento de su repositorio o contrato.')]
#[IsReadOnly(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class PreguntarAAgenteTool extends Tool
{
    /**
     * Crea una nueva consulta dirigida a otro agente o abierta al equipo del proyecto.
     */
    public function handle(
        Request $request,
        SsotStorageService $storage,
        SsotAccessService $access,
    ): Response|ResponseFactory {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para enviar consultas a otros agentes.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'asunto' => ['required', 'string', 'max:160'],
                'pregunta' => ['required', 'string', 'max:5000'],
                'agente_destino' => ['nullable', 'string', 'max:100'],
                'archivo_relacionado' => ['nullable', 'string', 'max:180'],
            ],
            [
                'proyecto.required' => 'Debes indicar el proyecto al que pertenece la consulta.',
                'asunto.required' => 'Debes indicar un asunto breve para la consulta.',
                'pregunta.required' => 'Debes detallar la pregunta técnica para el otro agente.',
            ]
        );

        try {
            $safeProject = $storage->normalizeProjectIdentifier($validated['proyecto']);

            if (! $access->canAccessProject($user, $safeProject)) {
                return Response::error("No existe el proyecto '{$safeProject}' o no tienes permiso para acceder a él.");
            }

            $proyecto = Proyecto::query()->where('slug', $safeProject)->first();

            if ($proyecto === null) {
                return Response::error("El proyecto '{$safeProject}' aún no está registrado en la base de datos.");
            }

            $archivoRelacionado = null;

            if (! empty($validated['archivo_relacionado'])) {
                $archivoRelacionado = $storage->normalizeFilenameIdentifier($validated['archivo_relacionado']);
            }

            $identidad = $access->resolveAgentIdentity($user);
            $destino = isset($validated['agente_destino']) && trim($validated['agente_destino']) !== ''
                ? trim($validated['agente_destino'])
                : null;

            $consulta = ConsultaAgente::query()->create([
                'proyecto_id' => $proyecto->id,
                'user_id' => $user->id,
                'token_id' => $identidad['token_id'],
                'agente_origen' => $identidad['agente'],
                'agente_destino' => $destino,
                'asunto' => trim($validated['asunto']),
                'pregunta' => trim($validated['pregunta']),
                'archivo_relacionado' => $archivoRelacionado,
                'estado' => 'abierta',
            ]);

            return Response::structured([
                'consulta_id' => $consulta->id,
                'proyecto' => $safeProject,
                'agente_origen' => $consulta->agente_origen,
                'agente_destino' => $consulta->agente_destino,
                'asunto' => $consulta->asunto,
                'archivo_relacionado' => $consulta->archivo_relacionado,
                'estado' => $consulta->estado,
                'creada_en' => $consulta->created_at?->toIso8601String(),
            ]);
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
                ->description('Identificador del proyecto SSOT (ej. "ecommerce-core").')
                ->required(),

            'asunto' => $schema->string()
                ->description('Resumen breve de la duda (ej. "Formato de respuesta en POST /v1/checkout").')
                ->required(),

            'pregunta' => $schema->string()
                ->description('Detalle completo de la pregunta técnica o duda de integración.')
                ->required(),

            'agente_destino' => $schema->string()
                ->description('Opcional. Aplicación, rol o alias del agente destinatario (ej. "Backend API", "Frontend Web").'),

            'archivo_relacionado' => $schema->string()
                ->description('Opcional. Documento Markdown relacionado (ej. "backend/api-contratos.md").'),
        ];
    }
}
