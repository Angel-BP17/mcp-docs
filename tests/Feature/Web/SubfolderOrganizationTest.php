<?php

use App\Enums\ModoGuardado;
use App\Exceptions\SsotPathException;
use App\Mcp\Servers\SsotDocsServer;
use App\Mcp\Tools\GuardarDocumentoTool;
use App\Mcp\Tools\LeerDocumentoTool;
use App\Mcp\Tools\ListarProyectosYDocsTool;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\SsotStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('permite crear, ver, editar, mover y eliminar archivos dentro de subcarpetas desde la web', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'tienda-online',
        'created_by' => $user->id,
    ]);

    // Crear en subcarpeta backend/auth.md
    $this->actingAs($user)
        ->post(route('archivos.store'), [
            'proyecto_slug' => $proyecto->slug,
            'archivo' => 'Backend / Auth API',
            'contenido' => "# Auth\n\nJWT + Sanctum",
            'modo' => ModoGuardado::Reemplazar->value,
        ])
        ->assertRedirect(route('archivos.show', [
            'proyecto' => $proyecto->slug,
            'archivo' => 'backend/auth-api.md',
        ]));

    // Ver y editar en subcarpeta
    $this->actingAs($user)
        ->get(route('archivos.show', ['proyecto' => $proyecto->slug, 'archivo' => 'backend/auth-api.md']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Show')
            ->where('documento.archivo', 'backend/auth-api.md')
            ->where('documento.carpeta', 'backend')
        );

    $this->actingAs($user)
        ->get(route('archivos.edit', ['proyecto' => $proyecto->slug, 'archivo' => 'backend/auth-api.md']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Form')
            ->where('documento.archivo', 'backend/auth-api.md')
        );

    // Mover a otra subcarpeta (frontend/v1/login.md)
    $this->actingAs($user)
        ->put(route('archivos.update', ['proyecto' => $proyecto->slug, 'archivo' => 'backend/auth-api.md']), [
            'nuevo_archivo' => 'frontend/v1/login.md',
            'contenido' => "# Login UI\n\nFormulario React",
            'modo' => ModoGuardado::Reemplazar->value,
        ])
        ->assertRedirect(route('archivos.show', [
            'proyecto' => $proyecto->slug,
            'archivo' => 'frontend/v1/login.md',
        ]));

    expect(Storage::disk('ssot')->exists('tienda-online/backend/auth-api.md'))->toBeFalse();
    expect(Storage::disk('ssot')->exists('tienda-online/frontend/v1/login.md'))->toBeTrue();

    // Proyecto lista el archivo con su carpeta
    $this->actingAs($user)
        ->get(route('proyectos.show', $proyecto->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proyectos/Show')
            ->where('documentos.0.archivo', 'frontend/v1/login.md')
            ->where('documentos.0.carpeta', 'frontend/v1')
        );

    // Eliminar limpia archivo y carpetas vacías
    $this->actingAs($user)
        ->delete(route('archivos.destroy', ['proyecto' => $proyecto->slug, 'archivo' => 'frontend/v1/login.md']))
        ->assertRedirect(route('proyectos.show', $proyecto->slug));

    expect(Storage::disk('ssot')->exists('tienda-online/frontend/v1/login.md'))->toBeFalse();
    expect(is_dir(Storage::disk('ssot')->path('tienda-online/frontend')))->toBeFalse();
});

it('permite a los agentes MCP guardar, listar y leer documentos en subcarpetas', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    Proyecto::factory()->create([
        'slug' => 'erp-core',
        'created_by' => $user->id,
    ]);

    SsotDocsServer::actingAs($user)->tool(GuardarDocumentoTool::class, [
        'proyecto' => 'erp-core',
        'archivo' => 'contabilidad/asientos.md',
        'contenido' => "# Asientos\n\nReglas contables",
    ])->assertOk()->assertSee('ssot://erp-core/contabilidad/asientos.md');

    SsotDocsServer::actingAs($user)->tool(ListarProyectosYDocsTool::class, [
        'proyecto' => 'erp-core',
    ])->assertOk()->assertSee('contabilidad/asientos.md');

    SsotDocsServer::actingAs($user)->tool(LeerDocumentoTool::class, [
        'proyecto' => 'erp-core',
        'archivo' => 'contabilidad/asientos.md',
    ])->assertOk()->assertSee('Reglas contables');
});

it('rechaza path traversal, barras invertidas y carpetas ocultas en rutas anidadas', function (string $rutaInvalida) {
    Storage::fake('ssot');
    $storage = app(SsotStorageService::class);

    expect(fn () => $storage->sanitizeMarkdownFilename($rutaInvalida))
        ->toThrow(SsotPathException::class);
})->with([
    '../secreto.md',
    'backend/../secreto.md',
    '.git/config.md',
    'backend/.oculto.md',
    '/absoluta/archivo.md',
    'backend//doble.md',
    'backend\\windows.md',
]);
