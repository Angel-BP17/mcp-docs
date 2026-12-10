<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\ConsultaAgente;
use App\Models\RespuestaAgente;
use App\Models\User;
use App\Services\SsotAccessService;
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

#[Name('responder-consulta-agente')]
#[Title('Responder Consulta en el Chat de Agentes')]
#[Description('Publica una respuesta en un hilo de consulta existente del chat entre agentes y opcionalmente marca la duda como resuelta.')]
#[IsReadOnly(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class ResponderConsultaAgenteTool extends Tool
{
    /**
     * Agrega una respuesta a la consulta indicada verificando acceso al proyecto.
     */
    public function handle(Request $request, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para responder consultas.');
        }

        $validated = $request->validate(
            [
                'consulta_id' => ['required', 'integer', 'min:1'],
                'mensaje' => ['required', 'string', 'max:5000'],
                'marcar_resuelta' => ['nullable', 'boolean'],
            ],
            [
                'consulta_id.required' => 'Debes indicar el ID de la consulta a responder.',
                'mensaje.required' => 'Debes escribir el mensaje de respuesta.',
            ]
        );

        $consulta = ConsultaAgente::query()
            ->with('proyecto')
            ->find($validated['consulta_id']);

        if ($consulta === null || $consulta->proyecto === null || ! $access->canAccessProject($user, $consulta->proyecto->slug)) {
            return Response::error("No existe la consulta #{$validated['consulta_id']} o no tienes permiso para responder en ella.");
        }

        $identidad = $access->resolveAgentIdentity($user);

        $respuesta = RespuestaAgente::query()->create([
            'consulta_id' => $consulta->id,
            'user_id' => $user->id,
            'token_id' => $identidad['token_id'],
            'agente_autor' => $identidad['agente'],
            'es_humano' => false,
            'mensaje' => trim($validated['mensaje']),
        ]);

        if (! empty($validated['marcar_resuelta'])) {
            $consulta->update([
                'estado' => 'resuelta',
                'resuelta_at' => now(),
            ]);
        } else {
            $consulta->touch();
        }

        return Response::structured([
            'consulta_id' => $consulta->id,
            'respuesta_id' => $respuesta->id,
            'proyecto' => $consulta->proyecto->slug,
            'agente_autor' => $respuesta->agente_autor,
            'estado_consulta' => $consulta->fresh()?->estado ?? $consulta->estado,
            'fecha' => $respuesta->created_at?->toIso8601String(),
        ]);
    }

    /**
     * Define el esquema de entrada de la herramienta.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'consulta_id' => $schema->integer()
                ->description('ID numérico de la consulta que se va a responder.')
                ->required(),

            'mensaje' => $schema->string()
                ->description('Respuesta técnica explicando el funcionamiento, contrato o decisión.')
                ->required(),

            'marcar_resuelta' => $schema->boolean()
                ->description('Si es true, marca la consulta como "resuelta" al publicar esta respuesta.')
                ->default(false),
        ];
    }
}
