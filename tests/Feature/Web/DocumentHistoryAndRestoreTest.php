<?php

use App\Enums\ModoGuardado;
use App\Mcp\Servers\SsotDocsServer;
use App\Mcp\Tools\HistorialDocumentoTool;
use App\Mcp\Tools\RestaurarDocumentoTool;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\SsotStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tempSsotRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ssot_git_test_'.uniqid('', true);
    File::ensureDirectoryExists($this->tempSsotRoot);
    config()->set('filesystems.disks.ssot.root', $this->tempSsotRoot);
    Storage::forgetDisk('ssot');
});

afterEach(function () {
    Storage::forgetDisk('ssot');

    if (isset($this->tempSsotRoot) && is_dir($this->tempSsotRoot)) {
        File::deleteDirectory($this->tempSsotRoot);
    }
});

it('registra historial real en Git, permite ver diff y restaurar desde la web', function () {
    config()->set('ssot.git.enabled', true);
    config()->set('ssot.git.remote_url', '');
    config()->set('ssot.git.branch', 'main');

    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'slug' => 'pagos-core',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $v1 = $storage->saveDocument('pagos-core', 'api.md', "# API\n\nVersión 1", ModoGuardado::Reemplazar, 'versión inicial');
    $v2 = $storage->saveDocument('pagos-core', 'api.md', "# API\n\nVersión 2", ModoGuardado::Reemplazar, 'segunda versión');

    expect($v1['git']['committed'])->toBeTrue();
    expect($v2['git']['committed'])->toBeTrue();

    $history = $storage->getDocumentHistory('pagos-core', 'api.md');
    expect($history)->toHaveCount(2);
    expect($history[0]['short_hash'])->toBe($v2['git']['commit_hash']);
    expect($history[1]['short_hash'])->toBe($v1['git']['commit_hash']);

    // Vista web incluye historial
    $this->actingAs($user)
        ->get(route('archivos.show', ['proyecto' => $proyecto->slug, 'archivo' => 'api.md']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Show')
            ->where('git_enabled', true)
            ->has('historial', 2)
        );

    // Endpoint JSON de revisión devuelve diff y contenido
    $this->actingAs($user)
        ->getJson(route('archivos.revision', [
            'proyecto' => $proyecto->slug,
            'archivo' => 'api.md',
            'commit' => $history[0]['commit_hash'],
        ]))
        ->assertOk()
        ->assertJsonPath('short_hash', $v2['git']['commit_hash'])
        ->assertJsonPath('contenido', "# API\n\nVersión 2");

    // Restaurar a v1 desde la web crea un tercer commit con el contenido original
    $this->actingAs($user)
        ->post(route('archivos.restore', [
            'proyecto' => $proyecto->slug,
            'archivo' => 'api.md',
            'commit' => $history[1]['commit_hash'],
        ]))
        ->assertRedirect(route('archivos.show', ['proyecto' => $proyecto->slug, 'archivo' => 'api.md']));

    expect($storage->readDocument('pagos-core', 'api.md')['contenido'])->toBe("# API\n\nVersión 1");
    expect($storage->getDocumentHistory('pagos-core', 'api.md'))->toHaveCount(3);
});

it('expone historial, diff y restauración mediante herramientas MCP', function () {
    config()->set('ssot.git.enabled', true);
    config()->set('ssot.git.remote_url', '');
    config()->set('ssot.git.branch', 'main');

    $user = User::factory()->create();
    Proyecto::factory()->create([
        'slug' => 'portal-web',
        'created_by' => $user->id,
    ]);

    $storage = app(SsotStorageService::class);
    $v1 = $storage->saveDocument('portal-web', 'reglas.md', "# Reglas\n\nInicial", ModoGuardado::Reemplazar, 'v1');
    $storage->saveDocument('portal-web', 'reglas.md', "# Reglas\n\nActualizado", ModoGuardado::Reemplazar, 'v2');

    $historyResponse = SsotDocsServer::actingAs($user)->tool(HistorialDocumentoTool::class, [
        'proyecto' => 'portal-web',
        'archivo' => 'reglas.md',
    ]);

    $historyResponse->assertOk()->assertSee('total_commits');

    $diffResponse = SsotDocsServer::actingAs($user)->tool(HistorialDocumentoTool::class, [
        'proyecto' => 'portal-web',
        'archivo' => 'reglas.md',
        'commit' => $v1['git']['commit_hash'],
    ]);

    $diffResponse->assertOk()->assertSee('Inicial');

    $restoreResponse = SsotDocsServer::actingAs($user)->tool(RestaurarDocumentoTool::class, [
        'proyecto' => 'portal-web',
        'archivo' => 'reglas.md',
        'commit' => $v1['git']['commit_hash'],
    ]);

    $restoreResponse->assertOk();
    expect($storage->readDocument('portal-web', 'reglas.md')['contenido'])->toBe("# Reglas\n\nInicial");
});

it('hace pull --rebase antes de push cuando el repositorio remoto tiene commits nuevos', function () {
    config()->set('ssot.git.enabled', true);
    config()->set('ssot.git.branch', 'main');

    $tempBase = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ssot_bare_'.uniqid('', true);
    $bareRepo = $tempBase.DIRECTORY_SEPARATOR.'remote.git';
    $otherClone = $tempBase.DIRECTORY_SEPARATOR.'other';

    File::ensureDirectoryExists($bareRepo);
    Process::path($bareRepo)->run(['git', 'init', '--bare', '-b', 'main'])->throw();

    config()->set('ssot.git.remote_url', $bareRepo);

    $storage = app(SsotStorageService::class);
    $first = $storage->saveDocument('core', 'a.md', '# A v1', ModoGuardado::Reemplazar, 'primer commit');
    expect($first['git']['pushed'])->toBeTrue();

    // Otro colaborador clona y sube un cambio a b.md en el remoto
    Process::run(['git', 'clone', $bareRepo, $otherClone])->throw();
    Process::path($otherClone)->run(['git', 'config', 'user.name', 'Otro'])->throw();
    Process::path($otherClone)->run(['git', 'config', 'user.email', 'otro@example.com'])->throw();
    File::ensureDirectoryExists($otherClone.DIRECTORY_SEPARATOR.'core');
    File::put($otherClone.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'b.md', '# B remoto');
    Process::path($otherClone)->run(['git', 'add', '-A'])->throw();
    Process::path($otherClone)->run(['git', 'commit', '-m', 'docs(core): b.md remoto'])->throw();
    Process::path($otherClone)->run(['git', 'push', 'origin', 'main'])->throw();

    // Ahora nuestra app guarda a.md: debe hacer pull --rebase y push sin error non-fast-forward
    $second = $storage->saveDocument('core', 'a.md', '# A v2', ModoGuardado::Reemplazar, 'segundo commit');

    expect($second['git']['committed'])->toBeTrue();
    expect($second['git']['pushed'])->toBeTrue();

    File::deleteDirectory($tempBase);
});
