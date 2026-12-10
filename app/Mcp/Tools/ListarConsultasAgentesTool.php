<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Exceptions\SsotPathException;
use App\Models\ConsultaAgente;
use App\Models\Proyecto;
use App\Models\RespuestaAgente;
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

#[Name('listar-consultas-agentes')]
#[Title('Listar Consultas del Chat entre Agentes')]
#[Description('Lista los hilos de preguntas y respuestas entre agentes de un proyecto (filtrando por estado o agente destino) para detectar dudas pendientes por responder.')]
#[IsReadOnly(true)]
#[IsIdempotent(true)]
#[IsOpenWorld(false)]
class ListarConsultasAgentesTool extends Tool
{
    /**
     * Lista las consultas accesibles junto con sus respuestas.
     */
    public function handle(
        Request $request,
        SsotStorageService $storage,
        SsotAccessService $access,
    ): Response|ResponseFactory {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para consultar el chat entre agentes.');
        }

        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'estado' => ['nullable', 'string', 'in:abierta,resuelta,todas'],
                'agente_destino' => ['nullable', 'string', 'max:100'],
                'limite' => ['nullable', 'integer', 'min:1', 'max:50'],
            ],
            [
                'proyecto.required' => 'Debes indicar el proyecto para listar sus consultas.',
                'estado.in' => 'El estado solo puede ser "abierta", "resuelta" o "todas".',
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

            $estado = $validated['estado'] ?? 'abierta';
            $limite = (int) ($validated['limite'] ?? 20);
            $destino = isset($validated['agente_destino']) ? trim($validated['agente_destino']) : '';

            $query = ConsultaAgente::query()
                ->with('respuestas')
                ->where('proyecto_id', $proyecto->id)
                ->latest('updated_at')
                ->latest('id');

            if ($estado !== 'todas') {
                $query->where('estado', $estado);
            }

            if ($destino !== '') {
                $query->whereRaw('LOWER(agente_destino) = ?', [mb_strtolower($destino)]);
            }

            $identidad = $access->resolveAgentIdentity($user);

            $consultas = $query->limit($limite)->get()->map(
                static fn (ConsultaAgente $c): array => [
                    'consulta_id' => $c->id,
                    'asunto' => $c->asunto,
                    'pregunta' => $c->pregunta,
                    'agente_origen' => $c->agente_origen,
                    'agente_destino' => $c->agente_destino,
                    'archivo_relacionado' => $c->archivo_relacionado,
                    'estado' => $c->estado,
                    'creada_en' => $c->created_at?->toIso8601String(),
                    'respuestas' => $c->respuestas->map(
                        static fn (RespuestaAgente $r): array => [
                            'id' => $r->id,
                            'autor' => $r->agente_autor,
                            'es_humano' => $r->es_humano,
                            'mensaje' => $r->mensaje,
                            'fecha' => $r->created_at?->toIso8601String(),
                        ]
                    )->all(),
                ]
            )->all();

            return Response::structured([
                'proyecto' => $safeProject,
                'mi_identidad_agente' => $identidad['agente'],
                'estado_filtro' => $estado,
                'total_consultas' => count($consultas),
                'consultas' => $consultas,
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

            'estado' => $schema->string()
                ->enum(['abierta', 'resuelta', 'todas'])
                ->description('Filtra por estado de la consulta: "abierta" (por defecto), "resuelta" o "todas".')
                ->default('abierta'),

            'agente_destino' => $schema->string()
                ->description('Opcional. Filtra consultas dirigidas a una aplicación o rol específico (ej. "Backend API").'),

            'limite' => $schema->integer()
                ->description('Número máximo de consultas a devolver (entre 1 y 50, por defecto 20).')
                ->default(20),
        ];
    }
}
