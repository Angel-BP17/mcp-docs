<?php

declare(strict_types=1);

use App\Enums\RolUsuario;
use App\Mcp\Prompts\InicializarProyectoSsotPrompt;
use App\Mcp\Prompts\SincronizarContratoApiPrompt;
use App\Mcp\Resources\DocumentoMarkdownResource;
use App\Mcp\Servers\SsotDocsServer;
use App\Mcp\Tools\BuscarEnDocsTool;
use App\Mcp\Tools\EliminarDocumentoTool;
use App\Mcp\Tools\GuardarDocumentoTool;
use App\Mcp\Tools\LeerDocumentoTool;
use App\Mcp\Tools\ListarProyectosYDocsTool;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    Role::findOrCreate(RolUsuario::Administrador->value, 'web');
    Role::findOrCreate(RolUsuario::Usuario->value, 'web');
});

it('creates replaces and appends markdown documents while sanitizing names', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);

    $createResponse = SsotDocsServer::actingAs($user)->tool(GuardarDocumentoTool::class, [
        'proyecto' => 'Mi Plataforma Pagos',
        'archivo' => 'API Contratos',
        'contenido' => "# API v1\n\n## POST /v1/payments",
        'modo' => 'reemplazar',
    ]);

    $createResponse
        ->assertOk()
        ->assertSee('mi-plataforma-pagos/api-contratos.md')
        ->assertSee('ssot://mi-plataforma-pagos/api-contratos.md');

    $appendResponse = SsotDocsServer::actingAs($user)->tool(GuardarDocumentoTool::class, [
        'proyecto' => 'mi-plataforma-pagos',
        'archivo' => 'api-contratos.md',
        'contenido' => '## GET /v1/payments/{id}',
        'modo' => 'anexar',
    ]);

    $appendResponse
        ->assertOk()
        ->assertSee('anexado');

    $savedPath = Storage::disk('ssot')->path('mi-plataforma-pagos/api-contratos.md');

    expect(File::exists($savedPath))->toBeTrue();
    expect(File::get($savedPath))->toBe("# API v1\n\n## POST /v1/payments\n## GET /v1/payments/{id}");
});

it('rejects path traversal payloads and forbidden extensions in guardar-documento', function (string $proyecto, string $archivo): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);

    $response = SsotDocsServer::actingAs($user)->tool(GuardarDocumentoTool::class, [
        'proyecto' => $proyecto,
        'archivo' => $archivo,
        'contenido' => '# Intento malicioso',
        'modo' => 'reemplazar',
    ]);

    $response->assertHasErrors();
})->with([
    'traversal en proyecto con ..' => ['../../etc', 'api-contratos.md'],
    'directorio oculto .git como proyecto' => ['.git', 'config.md'],
    'subruta en proyecto' => ['ecommerce/interno', 'api.md'],
    'traversal en archivo' => ['ecommerce', '../.env'],
    'subcarpeta en archivo' => ['ecommerce', 'sub/api.md'],
    'archivo oculto' => ['ecommerce', '.secreto.md'],
    'extension ejecutable php' => ['ecommerce', 'shell.php'],
]);

it('lists only accessible projects and markdown files ignoring hidden directories like .git', function (): void {
    Storage::fake('ssot');
    $root = Storage::disk('ssot')->path('');

    $admin = User::factory()->create();
    $admin->assignRole(RolUsuario::Administrador->value);

    Proyecto::factory()->create(['slug' => 'app-movil', 'created_by' => $admin->id]);
    Proyecto::factory()->create(['slug' => 'backend-core', 'created_by' => $admin->id]);

    File::ensureDirectoryExists($root.DIRECTORY_SEPARATOR.'.git');
    File::put($root.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'HEAD', 'ref: refs/heads/main');

    File::ensureDirectoryExists($root.DIRECTORY_SEPARATOR.'app-movil');
    File::put($root.DIRECTORY_SEPARATOR.'app-movil'.DIRECTORY_SEPARATOR.'arquitectura.md', '# Arquitectura Móvil');

    File::ensureDirectoryExists($root.DIRECTORY_SEPARATOR.'backend-core');
    File::put($root.DIRECTORY_SEPARATOR.'backend-core'.DIRECTORY_SEPARATOR.'api-contratos.md', '# Contratos Core');
    File::put($root.DIRECTORY_SEPARATOR.'backend-core'.DIRECTORY_SEPARATOR.'modelos-datos.md', '# Modelos Core');

    $allResponse = SsotDocsServer::actingAs($admin)->tool(ListarProyectosYDocsTool::class);

    $allResponse
        ->assertOk()
        ->assertSee('app-movil/arquitectura.md')
        ->assertSee('backend-core/api-contratos.md')
        ->assertDontSee('.git');

    $filteredResponse = SsotDocsServer::actingAs($admin)->tool(ListarProyectosYDocsTool::class, [
        'proyecto' => 'backend-core',
    ]);

    $filteredResponse
        ->assertOk()
        ->assertSee('backend-core/modelos-datos.md')
        ->assertDontSee('app-movil');
});

it('reads markdown content through both LeerDocumentoTool and DocumentoMarkdownResource', function (): void {
    Storage::fake('ssot');
    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);
    Proyecto::factory()->create(['slug' => 'logistica', 'created_by' => $user->id]);

    $projectDir = Storage::disk('ssot')->path('logistica');
    File::ensureDirectoryExists($projectDir);
    File::put($projectDir.DIRECTORY_SEPARATOR.'reglas-negocio.md', "# Reglas de Despacho\n\n- Validar stock antes de confirmar.");

    $toolResponse = SsotDocsServer::actingAs($user)->tool(LeerDocumentoTool::class, [
        'proyecto' => 'logistica',
        'archivo' => 'reglas-negocio',
    ]);

    $toolResponse
        ->assertOk()
        ->assertSee('Validar stock antes de confirmar.');

    $resourceResponse = SsotDocsServer::actingAs($user)->resource(DocumentoMarkdownResource::class, [
        'proyecto' => 'logistica',
        'archivo' => 'reglas-negocio.md',
    ]);

    $resourceResponse
        ->assertOk()
        ->assertSee('# Reglas de Despacho');
});

it('returns an error when reading a non-existent markdown document', function (): void {
    Storage::fake('ssot');
    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);
    Proyecto::factory()->create(['slug' => 'logistica', 'created_by' => $user->id]);

    $response = SsotDocsServer::actingAs($user)->tool(LeerDocumentoTool::class, [
        'proyecto' => 'logistica',
        'archivo' => 'inexistente.md',
    ]);

    $response->assertHasErrors();
});

it('searches keywords and regular expressions returning matching line numbers and paths', function (): void {
    Storage::fake('ssot');
    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);
    Proyecto::factory()->create(['slug' => 'fintech', 'created_by' => $user->id]);

    $projectDir = Storage::disk('ssot')->path('fintech');
    File::ensureDirectoryExists($projectDir);
    File::put(
        $projectDir.DIRECTORY_SEPARATOR.'api-contratos.md',
        implode("\n", [
            '# Contratos Fintech',
            '',
            '## Autenticación',
            'Enviar header Authorization: Bearer <token>',
            '',
            '## Endpoints',
            'POST /api/v1/transfers',
            'GET /api/v2/accounts/{uuid}',
        ])
    );

    $keywordResponse = SsotDocsServer::actingAs($user)->tool(BuscarEnDocsTool::class, [
        'consulta' => 'Authorization: Bearer',
    ]);

    $keywordResponse
        ->assertOk()
        ->assertSee('fintech/api-contratos.md')
        ->assertSee('"linea":4');

    $regexResponse = SsotDocsServer::actingAs($user)->tool(BuscarEnDocsTool::class, [
        'consulta' => '(POST|GET)\s+/api/v[0-9]+/[a-z]+',
        'proyecto' => 'fintech',
        'es_regex' => true,
    ]);

    $regexResponse
        ->assertOk()
        ->assertSee('POST /api/v1/transfers')
        ->assertSee('GET /api/v2/accounts/{uuid}');
});

it('returns a controlled error when buscar-en-docs receives an invalid regex', function (): void {
    Storage::fake('ssot');
    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);

    $response = SsotDocsServer::actingAs($user)->tool(BuscarEnDocsTool::class, [
        'consulta' => '[regex-sin-cerrar',
        'es_regex' => true,
    ]);

    $response->assertHasErrors();
});

it('deletes an obsolete markdown document from ssot storage', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $user->assignRole(RolUsuario::Usuario->value);
    Proyecto::factory()->create(['slug' => 'ecommerce', 'created_by' => $user->id]);

    $projectDir = Storage::disk('ssot')->path('ecommerce');
    $filePath = $projectDir.DIRECTORY_SEPARATOR.'legacy-soap.md';
    File::ensureDirectoryExists($projectDir);
    File::put($filePath, '# Legacy SOAP');

    $response = SsotDocsServer::actingAs($user)->tool(EliminarDocumentoTool::class, [
        'proyecto' => 'ecommerce',
        'archivo' => 'legacy-soap.md',
        'motivo' => 'migrado completamente a REST v2',
    ]);

    $response
        ->assertOk()
        ->assertSee('eliminado');

    expect(File::exists($filePath))->toBeFalse();
});

it('prevents users from reading searching modifying or deleting another users project via mcp', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $owner = User::factory()->create();
    $owner->assignRole(RolUsuario::Usuario->value);

    $outsider = User::factory()->create();
    $outsider->assignRole(RolUsuario::Usuario->value);

    SsotDocsServer::actingAs($owner)->tool(GuardarDocumentoTool::class, [
        'proyecto' => 'secreto-owner',
        'archivo' => 'arquitectura.md',
        'contenido' => '# Secreto Owner\n\nToken privado interno',
        'modo' => 'reemplazar',
    ])->assertOk();

    SsotDocsServer::actingAs($outsider)->tool(ListarProyectosYDocsTool::class)
        ->assertOk()
        ->assertDontSee('secreto-owner');

    SsotDocsServer::actingAs($outsider)->tool(BuscarEnDocsTool::class, [
        'consulta' => 'Secreto Owner',
    ])->assertOk()->assertDontSee('secreto-owner');

    SsotDocsServer::actingAs($outsider)->tool(LeerDocumentoTool::class, [
        'proyecto' => 'secreto-owner',
        'archivo' => 'arquitectura.md',
    ])->assertHasErrors();

    SsotDocsServer::actingAs($outsider)->resource(DocumentoMarkdownResource::class, [
        'proyecto' => 'secreto-owner',
        'archivo' => 'arquitectura.md',
    ])->assertHasErrors();

    SsotDocsServer::actingAs($outsider)->tool(GuardarDocumentoTool::class, [
        'proyecto' => 'secreto-owner',
        'archivo' => 'arquitectura.md',
        'contenido' => '# Sobrescrito',
    ])->assertHasErrors();

    SsotDocsServer::actingAs($outsider)->tool(EliminarDocumentoTool::class, [
        'proyecto' => 'secreto-owner',
        'archivo' => 'arquitectura.md',
    ])->assertHasErrors();
});

it('renders synchronization and initialization prompts for ai clients', function (): void {
    $syncBackend = SsotDocsServer::prompt(SincronizarContratoApiPrompt::class, [
        'proyecto' => 'omnicanal',
        'rol_repositorio' => 'backend-api',
    ]);

    $syncBackend
        ->assertOk()
        ->assertSee('Productor del Contrato')
        ->assertSee('ssot://omnicanal/api-contratos.md');

    $syncFrontend = SsotDocsServer::prompt(SincronizarContratoApiPrompt::class, [
        'proyecto' => 'omnicanal',
        'rol_repositorio' => 'frontend-web',
    ]);

    $syncFrontend
        ->assertOk()
        ->assertSee('Consumidor del Contrato');

    $initPrompt = SsotDocsServer::prompt(InicializarProyectoSsotPrompt::class, [
        'proyecto' => 'omnicanal',
        'aplicaciones' => 'API Laravel, Web Next.js, Móvil Flutter',
    ]);

    $initPrompt
        ->assertOk()
        ->assertSee('arquitectura.md')
        ->assertSee('api-contratos.md')
        ->assertSee('modelos-datos.md')
        ->assertSee('reglas-negocio.md');
});
