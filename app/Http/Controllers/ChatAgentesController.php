<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\SsotPathException;
use App\Http\Requests\ChatAgentes\StoreConsultaAgenteRequest;
use App\Http\Requests\ChatAgentes\StoreRespuestaAgenteRequest;
use App\Models\ConsultaAgente;
use App\Models\Proyecto;
use App\Models\RespuestaAgente;
use App\Services\SsotStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatAgentesController extends Controller
{
    public function __construct(
        private readonly SsotStorageService $storage,
    ) {}

    /**
     * Muestra el chat de consultas y respuestas entre agentes de los proyectos accesibles.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $proyectoFiltro = trim($request->string('proyecto')->toString());
        $estadoFiltro = trim($request->string('estado', 'todas')->toString());

        if (! in_array($estadoFiltro, ['todas', 'abierta', 'resuelta'], true)) {
            $estadoFiltro = 'todas';
        }

        $proyectos = Proyecto::query()
            ->accessibleBy($user)
            ->orderBy('nombre')
            ->orderBy('id')
            ->get(['id', 'nombre', 'slug', 'stack'])
            ->all();

        $proyectoIds = array_map(static fn (Proyecto $p): int => $p->id, $proyectos);

        $query = ConsultaAgente::query()
            ->with(['proyecto:id,nombre,slug,stack', 'respuestas'])
            ->whereIn('proyecto_id', $proyectoIds)
            ->latest('updated_at')
            ->latest('id');

        if ($proyectoFiltro !== '') {
            $matched = collect($proyectos)->firstWhere('slug', $proyectoFiltro);

            if ($matched !== null) {
                $query->where('proyecto_id', $matched->id);
            } else {
                $proyectoFiltro = '';
            }
        }

        if ($estadoFiltro !== 'todas') {
            $query->where('estado', $estadoFiltro);
        }

        $consultas = $query->limit(50)->get()->map(
            static fn (ConsultaAgente $c): array => [
                'id' => $c->id,
                'asunto' => $c->asunto,
                'pregunta' => $c->pregunta,
                'agente_origen' => $c->agente_origen,
                'agente_destino' => $c->agente_destino,
                'archivo_relacionado' => $c->archivo_relacionado,
                'estado' => $c->estado,
                'resuelta_at' => $c->resuelta_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String(),
                'updated_at' => $c->updated_at?->toIso8601String(),
                'proyecto' => [
                    'id' => $c->proyecto->id,
                    'nombre' => $c->proyecto->nombre,
                    'slug' => $c->proyecto->slug,
                    'stack' => $c->proyecto->stack,
                ],
                'respuestas' => $c->respuestas->map(
                    static fn (RespuestaAgente $r): array => [
                        'id' => $r->id,
                        'agente_autor' => $r->agente_autor,
                        'es_humano' => $r->es_humano,
                        'mensaje' => $r->mensaje,
                        'created_at' => $r->created_at?->toIso8601String(),
                    ]
                )->all(),
            ]
        )->all();

        return Inertia::render('ChatAgentes/Index', [
            'consultas' => $consultas,
            'proyectos' => $proyectos,
            'filters' => [
                'proyecto' => $proyectoFiltro,
                'estado' => $estadoFiltro,
            ],
        ]);
    }

    /**
     * Crea una nueva consulta en el chat desde la interfaz web.
     */
    public function store(StoreConsultaAgenteRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $validated = $request->validated();
        $proyecto = Proyecto::query()
            ->accessibleBy($user)
            ->where('slug', $validated['proyecto_slug'])
            ->first();

        abort_if($proyecto === null, 404);

        $archivoRelacionado = null;

        if (! empty($validated['archivo_relacionado'])) {
            try {
                $archivoRelacionado = $this->storage->normalizeFilenameIdentifier($validated['archivo_relacionado']);
            } catch (SsotPathException $exception) {
                return back()->withErrors(['archivo_relacionado' => $exception->getMessage()])->withInput();
            }
        }

        $destino = isset($validated['agente_destino']) && trim($validated['agente_destino']) !== ''
            ? trim($validated['agente_destino'])
            : null;

        $consulta = ConsultaAgente::query()->create([
            'proyecto_id' => $proyecto->id,
            'user_id' => $user->id,
            'token_id' => null,
            'agente_origen' => $user->name,
            'agente_destino' => $destino,
            'asunto' => trim($validated['asunto']),
            'pregunta' => trim($validated['pregunta']),
            'archivo_relacionado' => $archivoRelacionado,
            'estado' => 'abierta',
        ]);

        return back()
            ->with('success', "Consulta #{$consulta->id} publicada en el chat.")
            ->with('selected_consulta_id', $consulta->id);
    }

    /**
     * Publica una respuesta humana desde la web en un hilo existente.
     */
    public function reply(StoreRespuestaAgenteRequest $request, ConsultaAgente $consulta): RedirectResponse
    {
        $user = $request->user();
        $consulta->loadMissing('proyecto');
        abort_if($user === null || $consulta->proyecto === null || ! $user->can('view', $consulta->proyecto), 404);

        $validated = $request->validated();

        RespuestaAgente::query()->create([
            'consulta_id' => $consulta->id,
            'user_id' => $user->id,
            'token_id' => null,
            'agente_autor' => $user->name,
            'es_humano' => true,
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

        return back()->with('success', 'Respuesta enviada al hilo de agentes.');
    }

    /**
     * Alterna el estado de una consulta entre abierta y resuelta.
     */
    public function toggleStatus(Request $request, ConsultaAgente $consulta): RedirectResponse
    {
        $user = $request->user();
        $consulta->loadMissing('proyecto');
        abort_if($user === null || $consulta->proyecto === null || ! $user->can('view', $consulta->proyecto), 404);

        $nuevoEstado = $consulta->estado === 'resuelta' ? 'abierta' : 'resuelta';

        $consulta->update([
            'estado' => $nuevoEstado,
            'resuelta_at' => $nuevoEstado === 'resuelta' ? now() : null,
        ]);

        return back()->with(
            'success',
            $nuevoEstado === 'resuelta' ? 'Consulta marcada como resuelta.' : 'Consulta reabierta.'
        );
    }
}
