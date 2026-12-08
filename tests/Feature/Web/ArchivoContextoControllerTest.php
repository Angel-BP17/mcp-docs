<?php

declare(strict_types=1);

use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('creates views updates renames and deletes context markdown files', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $user = User::factory()->create();
    Proyecto::factory()->create([
        'nombre' => 'Ecommerce',
        'slug' => 'ecommerce',
        'created_by' => $user->id,
    ]);

    $storeResponse = $this->actingAs($user)->post('/archivos', [
        'proyecto_slug' => 'ecommerce',
        'archivo' => 'contratos-v1',
        'contenido' => "# Contratos v1\n\nGET /api/v1/orders",
        'modo' => 'reemplazar',
        'mensaje_commit' => 'alta inicial',
    ]);

    $storeResponse->assertRedirect('/proyectos/ecommerce/archivos/contratos-v1.md');
    expect(File::exists(Storage::disk('ssot')->path('ecommerce/contratos-v1.md')))->toBeTrue();

    $showResponse = $this->actingAs($user)->get('/proyectos/ecommerce/archivos/contratos-v1.md');
    $showResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Show')
            ->where('documento.archivo', 'contratos-v1.md')
        );

    $updateResponse = $this->actingAs($user)->put('/proyectos/ecommerce/archivos/contratos-v1.md', [
        'nuevo_archivo' => 'api-contratos.md',
        'contenido' => "# Contratos v2\n\nPOST /api/v2/orders",
        'modo' => 'reemplazar',
        'mensaje_commit' => 'renombrar a api-contratos',
    ]);

    $updateResponse->assertRedirect('/proyectos/ecommerce/archivos/api-contratos.md');
    expect(File::exists(Storage::disk('ssot')->path('ecommerce/contratos-v1.md')))->toBeFalse();
    expect(File::exists(Storage::disk('ssot')->path('ecommerce/api-contratos.md')))->toBeTrue();

    $indexSearchResponse = $this->actingAs($user)->get('/archivos?proyecto=ecommerce&consulta=POST');
    $indexSearchResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Archivos/Index')
            ->has('coincidencias', 1)
        );

    $deleteResponse = $this->actingAs($user)->delete('/proyectos/ecommerce/archivos/api-contratos.md');
    $deleteResponse->assertRedirect('/proyectos/ecommerce');
    expect(File::exists(Storage::disk('ssot')->path('ecommerce/api-contratos.md')))->toBeFalse();
});
