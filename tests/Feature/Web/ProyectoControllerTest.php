<?php

declare(strict_types=1);

use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('creates a project with base markdown templates and renders its detail view', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();

    $storeResponse = $this->actingAs($user)->post('/proyectos', [
        'nombre' => 'Plataforma Pagos',
        'slug' => 'plataforma-pagos',
        'descripcion' => 'Core de pagos multi-app',
        'stack' => 'API Laravel, Web React',
        'inicializar_plantillas' => true,
    ]);

    $storeResponse->assertRedirect('/proyectos/plataforma-pagos');

    $proyecto = Proyecto::query()->where('slug', 'plataforma-pagos')->first();
    expect($proyecto)->not->toBeNull();

    $projectDir = Storage::disk('ssot')->path('plataforma-pagos');
    expect(File::exists($projectDir.DIRECTORY_SEPARATOR.'arquitectura.md'))->toBeTrue();
    expect(File::exists($projectDir.DIRECTORY_SEPARATOR.'api-contratos.md'))->toBeTrue();
    expect(File::exists($projectDir.DIRECTORY_SEPARATOR.'modelos-datos.md'))->toBeTrue();
    expect(File::exists($projectDir.DIRECTORY_SEPARATOR.'reglas-negocio.md'))->toBeTrue();

    $showResponse = $this->actingAs($user)->get('/proyectos/plataforma-pagos');
    $showResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proyectos/Show')
            ->where('proyecto.slug', 'plataforma-pagos')
            ->has('documentos', 4)
        );
});

it('renames the ssot directory when updating a project slug and deletes it on destroy', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    $proyecto = Proyecto::factory()->create([
        'nombre' => 'Logistica',
        'slug' => 'logistica',
        'created_by' => $user->id,
    ]);

    $oldDir = Storage::disk('ssot')->path('logistica');
    File::ensureDirectoryExists($oldDir);
    File::put($oldDir.DIRECTORY_SEPARATOR.'arquitectura.md', '# Logistica');

    $updateResponse = $this->actingAs($user)->put('/proyectos/logistica', [
        'nombre' => 'Logistica Global',
        'slug' => 'logistica-global',
        'descripcion' => 'Actualizado',
        'stack' => 'Go, React',
    ]);

    $updateResponse->assertRedirect('/proyectos/logistica-global');

    expect(File::isDirectory($oldDir))->toBeFalse();
    expect(File::exists(Storage::disk('ssot')->path('logistica-global/arquitectura.md')))->toBeTrue();

    $deleteResponse = $this->actingAs($user)->delete('/proyectos/logistica-global');

    $deleteResponse->assertRedirect('/proyectos');
    expect(Proyecto::query()->where('slug', 'logistica-global')->exists())->toBeFalse();
    expect(File::isDirectory(Storage::disk('ssot')->path('logistica-global')))->toBeFalse();
});
