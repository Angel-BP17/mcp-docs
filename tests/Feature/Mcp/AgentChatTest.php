<?php

use App\Mcp\Servers\SsotDocsServer;
use App\Mcp\Tools\ListarConsultasAgentesTool;
use App\Mcp\Tools\PreguntarAAgenteTool;
use App\Mcp\Tools\ResponderConsultaAgenteTool;
use App\Models\ConsultaAgente;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('permite emitir tokens con aplicación/rol y los muestra en el módulo de tokens', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('mcp-tokens.index'))
        ->post(route('mcp-tokens.store'), [
            'name' => 'antigravity-laptop',
            'aplicacion' => 'Backend API',
        ])
        ->assertRedirect(route('mcp-tokens.index'))
        ->assertSessionHas('new_token');

    $this->actingAs($user)
        ->get(route('mcp-tokens.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Tokens/Index')
            ->where('tokens.0.name', 'antigravity-laptop')
            ->where('tokens.0.aplicacion', 'Backend API')
        );
});

it('identifica al agente por su aplicación o nombre de token en las herramientas MCP del chat', function () {
    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'pagos-app',
        'created_by' => $user->id,
    ]);

    // Token con aplicación definida
    $tokenBackend = $user->createToken('antigravity-pc');
    $tokenBackend->accessToken->forceFill(['aplicacion' => 'Backend API'])->save();

    // Token sin aplicación (usa el nombre del token como respaldo)
    $tokenFrontend = $user->createToken('cursor-frontend');

    // 1. Agente Backend abre consulta dirigida a Frontend
    $user->withAccessToken($tokenBackend->accessToken);
    $askResponse = SsotDocsServer::actingAs($user)->tool(PreguntarAAgenteTool::class, [
        'proyecto' => $proyecto->slug,
        'asunto' => 'Formato de moneda en checkout',
        'pregunta' => '¿Envían el monto en centavos o en decimal?',
        'agente_destino' => 'cursor-frontend',
        'archivo_relacionado' => 'backend/api-contratos.md',
    ]);

    $askResponse->assertOk()->assertSee('Backend API');

    $consulta = ConsultaAgente::query()->first();
    expect($consulta)->not->toBeNull();
    expect($consulta->agente_origen)->toBe('Backend API');
    expect($consulta->token_id)->toBe($tokenBackend->accessToken->id);
    expect($consulta->archivo_relacionado)->toBe('backend/api-contratos.md');

    // 2. Agente Frontend lista consultas abiertas dirigidas a él
    $user->withAccessToken($tokenFrontend->accessToken);
    $listResponse = SsotDocsServer::actingAs($user)->tool(ListarConsultasAgentesTool::class, [
        'proyecto' => $proyecto->slug,
        'estado' => 'abierta',
        'agente_destino' => 'cursor-frontend',
    ]);

    $listResponse->assertOk()
        ->assertSee('cursor-frontend')
        ->assertSee('Formato de moneda en checkout');

    // 3. Agente Frontend responde y marca como resuelta
    $replyResponse = SsotDocsServer::actingAs($user)->tool(ResponderConsultaAgenteTool::class, [
        'consulta_id' => $consulta->id,
        'mensaje' => 'Lo enviamos en centavos (entero).',
        'marcar_resuelta' => true,
    ]);

    $replyResponse->assertOk()->assertSee('resuelta');

    $consulta->refresh();
    expect($consulta->estado)->toBe('resuelta');
    expect($consulta->resuelta_at)->not->toBeNull();
    expect($consulta->respuestas)->toHaveCount(1);
    expect($consulta->respuestas->first()->agente_autor)->toBe('cursor-frontend');
    expect($consulta->respuestas->first()->es_humano)->toBeFalse();
});

it('bloquea el acceso al chat MCP si el usuario no pertenece al proyecto', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $proyecto = Proyecto::factory()->create([
        'slug' => 'privado',
        'created_by' => $owner->id,
    ]);

    $consulta = ConsultaAgente::query()->create([
        'proyecto_id' => $proyecto->id,
        'user_id' => $owner->id,
        'agente_origen' => 'Backend API',
        'asunto' => 'Duda privada',
        'pregunta' => 'Detalle interno',
        'estado' => 'abierta',
    ]);

    SsotDocsServer::actingAs($stranger)->tool(PreguntarAAgenteTool::class, [
        'proyecto' => $proyecto->slug,
        'asunto' => 'Intento',
        'pregunta' => 'Hola',
    ])->assertHasErrors();

    SsotDocsServer::actingAs($stranger)->tool(ResponderConsultaAgenteTool::class, [
        'consulta_id' => $consulta->id,
        'mensaje' => 'Intento',
    ])->assertHasErrors();
});

it('permite ver, crear, responder como humano y cambiar estado en la web de Chat de Agentes', function () {
    $user = User::factory()->create(['name' => 'Angel Admin']);
    $otherUser = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'erp-web',
        'created_by' => $user->id,
    ]);

    // Crear consulta desde web
    $this->actingAs($user)
        ->post(route('chat-agentes.store'), [
            'proyecto_slug' => $proyecto->slug,
            'agente_destino' => 'Backend API',
            'asunto' => 'Validar webhook',
            'pregunta' => '¿Qué cabecera usa el webhook?',
        ])
        ->assertRedirect();

    $consulta = ConsultaAgente::query()->first();
    expect($consulta)->not->toBeNull();

    // Usuario sin acceso recibe 404
    $this->actingAs($otherUser)
        ->post(route('chat-agentes.reply', $consulta->id), ['mensaje' => 'Hack'])
        ->assertNotFound();

    // Respuesta humana desde web
    $this->actingAs($user)
        ->post(route('chat-agentes.reply', $consulta->id), [
            'mensaje' => 'Usa X-Webhook-Signature.',
            'marcar_resuelta' => true,
        ])
        ->assertRedirect();

    expect($consulta->fresh()->estado)->toBe('resuelta');
    expect($consulta->respuestas()->first()->es_humano)->toBeTrue();
    expect($consulta->respuestas()->first()->agente_autor)->toBe('Angel Admin');

    // Reabrir hilo
    $this->actingAs($user)
        ->patch(route('chat-agentes.toggle-status', $consulta->id))
        ->assertRedirect();

    expect($consulta->fresh()->estado)->toBe('abierta');

    // Index con filtros
    $this->actingAs($user)
        ->get(route('chat-agentes.index', ['proyecto' => $proyecto->slug, 'estado' => 'abierta']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('ChatAgentes/Index')
            ->has('consultas', 1)
            ->where('consultas.0.asunto', 'Validar webhook')
        );
});
