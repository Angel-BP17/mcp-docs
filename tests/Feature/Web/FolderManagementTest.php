<?php

use App\Enums\ModoGuardado;
use App\Models\Documento;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\SsotStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('permite crear carpetas vacías directamente desde el módulo de proyectos y validarlas', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'vs-explorer',
        'created_by' => $user->id,
    ]);

    // Usuario sin acceso -> 404
    $this->actingAs($otherUser)
        ->post(route('carpetas.store', $proyecto->slug), ['nombre' => 'backend/auth'])
        ->assertNotFound();

    // Crear carpeta vacía desde proyectos
    $this->actingAs($user)
        ->post(route('carpetas.store', $proyecto->slug), ['nombre' => 'Backend / Auth'])
        ->assertRedirect(route('proyectos.show', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend/auth']));

    expect(is_dir(Storage::disk('ssot')->path('vs-explorer/backend/auth')))->toBeTrue();

    // Aparece en proyectos.show y en carpetasPorProyecto de archivos.create aunque esté vacía
    $this->actingAs($user)
        ->get(route('proyectos.show', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend/auth']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proyectos/Show')
            ->where('carpetas', ['backend', 'backend/auth'])
            ->where('carpeta_activa', 'backend/auth')
        );

    $this->actingAs($user)
        ->get(route('archivos.create', ['proyecto' => $proyecto->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where("carpetasPorProyecto.{$proyecto->slug}", ['backend', 'backend/auth'])
        );

    // Rechaza duplicado y path traversal
    $this->actingAs($user)
        ->post(route('carpetas.store', $proyecto->slug), ['nombre' => 'backend/auth'])
        ->assertSessionHasErrors('nombre');

    $this->actingAs($user)
        ->post(route('carpetas.store', $proyecto->slug), ['nombre' => '../fuera'])
        ->assertSessionHasErrors('nombre');
});

it('expone carpetas con ancestros ordenadas y valida carpeta_activa en proyectos.show', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'plataforma-ssot',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $storage->saveDocument($proyecto->slug, 'frontend/v2/rutas.md', '# Rutas', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'backend/auth.md', '# Auth', ModoGuardado::Reemplazar);

    $this->actingAs($user)
        ->get(route('proyectos.show', ['proyecto' => $proyecto->slug, 'carpeta' => 'frontend/v2']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proyectos/Show')
            ->where('carpetas', ['backend', 'frontend', 'frontend/v2'])
            ->where('carpeta_activa', 'frontend/v2')
            ->where('proyecto.puede_editar', true)
        );

    $this->actingAs($user)
        ->get(route('proyectos.show', ['proyecto' => $proyecto->slug, 'carpeta' => '../secreto']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proyectos/Show')
            ->where('carpeta_activa', '')
        );
});

it('permite mover archivos entre carpetas y a la raíz actualizando índice y limpiando carpetas vacías', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'ecommerce',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $storage->saveDocument($proyecto->slug, 'backend/v1/pagos.md', '# Pagos', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'shared/pagos.md', '# Pagos duplicado', ModoGuardado::Reemplazar);

    // Usuario sin acceso recibe 404
    $this->actingAs($otherUser)
        ->patch(route('archivos.move', ['proyecto' => $proyecto->slug, 'archivo' => 'backend/v1/pagos.md']), [
            'carpeta_destino' => 'core',
        ])
        ->assertNotFound();

    // Conflicto con archivo existente en destino
    $this->actingAs($user)
        ->from(route('proyectos.show', $proyecto->slug))
        ->patch(route('archivos.move', ['proyecto' => $proyecto->slug, 'archivo' => 'backend/v1/pagos.md']), [
            'carpeta_destino' => 'shared',
        ])
        ->assertSessionHasErrors('carpeta_destino');

    // Mover a carpeta core
    $this->actingAs($user)
        ->from(route('proyectos.show', $proyecto->slug))
        ->patch(route('archivos.move', ['proyecto' => $proyecto->slug, 'archivo' => 'backend/v1/pagos.md']), [
            'carpeta_destino' => 'core',
        ])
        ->assertRedirect(route('proyectos.show', $proyecto->slug));

    expect(Storage::disk('ssot')->exists('ecommerce/backend/v1/pagos.md'))->toBeFalse();
    expect(is_dir(Storage::disk('ssot')->path('ecommerce/backend')))->toBeFalse();
    expect(Storage::disk('ssot')->exists('ecommerce/core/pagos.md'))->toBeTrue();
    expect(Documento::query()->where('ruta_relativa', 'ecommerce/backend/v1/pagos.md')->exists())->toBeFalse();
    expect(Documento::query()->where('ruta_relativa', 'ecommerce/core/pagos.md')->exists())->toBeTrue();

    // Mover a la raíz
    $this->actingAs($user)
        ->patch(route('archivos.move', ['proyecto' => $proyecto->slug, 'archivo' => 'core/pagos.md']), [
            'carpeta_destino' => '',
        ])
        ->assertRedirect();

    expect(Storage::disk('ssot')->exists('ecommerce/core/pagos.md'))->toBeFalse();
    expect(Storage::disk('ssot')->exists('ecommerce/pagos.md'))->toBeTrue();
    expect(Documento::query()->where('ruta_relativa', 'ecommerce/pagos.md')->exists())->toBeTrue();
});

it('permite renombrar o mover carpetas completas y valida conflictos y permisos', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'portal-api',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $storage->saveDocument($proyecto->slug, 'backend/auth.md', '# Auth', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'backend/v1/users.md', '# Users', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'existente/otro.md', '# Otro', ModoGuardado::Reemplazar);

    // Usuario sin acceso -> 404
    $this->actingAs($otherUser)
        ->patch(route('carpetas.update', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend']), [
            'nuevo_nombre' => 'api',
        ])
        ->assertNotFound();

    // Rechaza mover dentro de un descendiente
    $this->actingAs($user)
        ->patch(route('carpetas.update', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend']), [
            'nuevo_nombre' => 'backend/sub',
        ])
        ->assertSessionHasErrors('nuevo_nombre');

    // Rechaza destino ya existente
    $this->actingAs($user)
        ->patch(route('carpetas.update', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend']), [
            'nuevo_nombre' => 'existente',
        ])
        ->assertSessionHasErrors('nuevo_nombre');

    // Rechaza path traversal
    $this->actingAs($user)
        ->patch(route('carpetas.update', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend']), [
            'nuevo_nombre' => '../fuera',
        ])
        ->assertSessionHasErrors('nuevo_nombre');

    // Renombrar/mover válido
    $this->actingAs($user)
        ->patch(route('carpetas.update', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend']), [
            'nuevo_nombre' => 'servicios/backend',
        ])
        ->assertRedirect(route('proyectos.show', ['proyecto' => $proyecto->slug, 'carpeta' => 'servicios/backend']));

    expect(Storage::disk('ssot')->exists('portal-api/servicios/backend/auth.md'))->toBeTrue();
    expect(Storage::disk('ssot')->exists('portal-api/servicios/backend/v1/users.md'))->toBeTrue();
    expect(Documento::query()->where('ruta_relativa', 'portal-api/servicios/backend/v1/users.md')->exists())->toBeTrue();
    expect(Documento::query()->where('ruta_relativa', 'portal-api/backend/auth.md')->exists())->toBeFalse();
});

it('elimina una carpeta completa y sus documentos manteniendo el directorio del proyecto', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'docs-app',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $storage->saveDocument($proyecto->slug, 'legacy/v1/old.md', '# Old', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'legacy/v1/notes.md', '# Notes', ModoGuardado::Reemplazar);

    $this->actingAs($otherUser)
        ->delete(route('carpetas.destroy', ['proyecto' => $proyecto->slug, 'carpeta' => 'legacy/v1']))
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('carpetas.destroy', ['proyecto' => $proyecto->slug, 'carpeta' => 'legacy/v1']))
        ->assertRedirect(route('proyectos.show', ['proyecto' => $proyecto->slug]));

    expect(Storage::disk('ssot')->exists('docs-app/legacy/v1/old.md'))->toBeFalse();
    expect(Documento::query()->where('ruta_relativa', 'docs-app/legacy/v1/old.md')->exists())->toBeFalse();
    expect(is_dir(Storage::disk('ssot')->path('docs-app')))->toBeTrue();
});

it('pasa carpetaSeleccionada y carpetasPorProyecto al crear archivo con query carpeta', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'mi-app',
        'created_by' => $user->id,
    ]);

    app(SsotStorageService::class)->saveDocument($proyecto->slug, 'backend/base.md', '# Base', ModoGuardado::Reemplazar);

    $this->actingAs($user)
        ->get(route('archivos.create', ['proyecto' => $proyecto->slug, 'carpeta' => 'nueva']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Form')
            ->where('carpetaSeleccionada', 'nueva')
            ->where("carpetasPorProyecto.{$proyecto->slug}", ['backend'])
            ->where('volverUrl', route('proyectos.show', ['proyecto' => $proyecto->slug, 'carpeta' => 'nueva']))
        );
});

it('filtra por carpeta en archivos.index y redirige al archivo movido desde archivos.show', function () {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'crm-docs',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $storage->saveDocument($proyecto->slug, 'raiz.md', '# Raíz', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'backend/api.md', '# API', ModoGuardado::Reemplazar);
    $storage->saveDocument($proyecto->slug, 'frontend/ui.md', '# UI', ModoGuardado::Reemplazar);

    // Filtro por carpeta específica en archivos.index
    $this->actingAs($user)
        ->get(route('archivos.index', ['proyecto' => $proyecto->slug, 'carpeta' => 'backend']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Index')
            ->has('archivos', 1)
            ->where('archivos.0.archivo', 'backend/api.md')
            ->where('carpetasDisponibles', ['backend', 'frontend'])
        );

    // Filtro por raíz en archivos.index
    $this->actingAs($user)
        ->get(route('archivos.index', ['proyecto' => $proyecto->slug, 'carpeta' => '__root__']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('archivos', 1)
            ->where('archivos.0.archivo', 'raiz.md')
        );

    // Mover con redirect_to_file desde archivos.show redirige a la nueva ruta del archivo
    $this->actingAs($user)
        ->patch(route('archivos.move', ['proyecto' => $proyecto->slug, 'archivo' => 'raiz.md']), [
            'carpeta_destino' => 'frontend',
            'redirect_to_file' => true,
        ])
        ->assertRedirect(route('archivos.show', ['proyecto' => $proyecto->slug, 'archivo' => 'frontend/raiz.md']));
});

it('registra un único commit Git al mover una carpeta con múltiples archivos', function () {
    $tempSsotRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ssot_folder_git_'.uniqid('', true);
    File::ensureDirectoryExists($tempSsotRoot);
    config()->set('filesystems.disks.ssot.root', $tempSsotRoot);
    Storage::forgetDisk('ssot');

    config()->set('ssot.git.enabled', true);
    config()->set('ssot.git.remote_url', '');
    config()->set('ssot.git.branch', 'main');

    try {
        $user = User::factory()->create();
        $proyecto = Proyecto::factory()->create([
            'slug' => 'finanzas',
            'created_by' => $user->id,
        ]);

        $storage = app(SsotStorageService::class);
        $storage->saveDocument($proyecto->slug, 'modulo/uno.md', '# Uno', ModoGuardado::Reemplazar);
        $storage->saveDocument($proyecto->slug, 'modulo/dos.md', '# Dos', ModoGuardado::Reemplazar);

        $beforeCount = (int) trim(
            Process::path($tempSsotRoot)->run(['git', 'rev-list', '--count', 'HEAD'])->throw()->output()
        );

        $result = $storage->renameFolder($proyecto->slug, 'modulo', 'core/modulo');

        $afterCount = (int) trim(
            Process::path($tempSsotRoot)->run(['git', 'rev-list', '--count', 'HEAD'])->throw()->output()
        );

        expect($result['archivos_movidos'])->toBe(2);
        expect($result['git']['committed'])->toBeTrue();
        expect($afterCount - $beforeCount)->toBe(1);
    } finally {
        Storage::forgetDisk('ssot');
        if (is_dir($tempSsotRoot)) {
            File::deleteDirectory($tempSsotRoot);
        }
    }
});
