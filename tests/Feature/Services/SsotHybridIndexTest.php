<?php

declare(strict_types=1);

use App\Enums\ModoGuardado;
use App\Models\Documento;
use App\Models\Proyecto;
use App\Services\SsotStorageService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('indexes markdown documents and skills into the database on save and removes them on delete', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $storage = app(SsotStorageService::class);

    $storage->saveDocument(
        proyecto: 'fintech',
        archivo: 'api-contratos.md',
        contenido: "# Contratos de Pagos\n\nPOST /api/v1/charges",
        modo: ModoGuardado::Reemplazar,
    );

    $storage->saveDocument(
        proyecto: 'fintech',
        archivo: 'tailwind-skill.md',
        contenido: "---\nname: tailwind-design-system\ntags: [tailwind, oklch, tokens]\n---\n\n# Tailwind Tokens\n\nUsar OKLCH.",
        modo: ModoGuardado::Reemplazar,
    );

    $contrato = Documento::query()->where('ruta_relativa', 'fintech/api-contratos.md')->first();
    $skill = Documento::query()->where('ruta_relativa', 'fintech/tailwind-skill.md')->first();

    expect($contrato)->not->toBeNull();
    expect($contrato?->titulo)->toBe('Contratos de Pagos');
    expect($contrato?->tipo)->toBe('contexto');
    expect($contrato?->total_lineas)->toBe(3);

    expect($skill)->not->toBeNull();
    expect($skill?->tipo)->toBe('skill');
    expect($skill?->tags)->toContain('tailwind', 'oklch', 'tokens');

    $storage->deleteDocument('fintech', 'api-contratos.md');
    expect(Documento::query()->where('ruta_relativa', 'fintech/api-contratos.md')->exists())->toBeFalse();
});

it('uses the database index to pre-filter candidate files during literal search', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $storage = app(SsotStorageService::class);

    $storage->saveDocument('core', 'arquitectura.md', "# Arquitectura\n\nUso de PostgreSQL.");
    $storage->saveDocument('core', 'api-contratos.md', "# API\n\nPOST /v1/webhooks/stripe");
    $storage->saveDocument('core', 'modelos-datos.md', "# Modelos\n\nTabla users y proyectos.");

    $result = $storage->searchInDocs(consulta: 'webhooks/stripe');

    expect($result['archivos_analizados'])->toBe(1);
    expect($result['total_coincidencias'])->toBe(1);
    expect($result['coincidencias'][0]['archivo'])->toBe('api-contratos.md');
    expect($result['coincidencias'][0]['linea'])->toBe(3);
});

it('reindexes markdown files from disk and prunes orphaned database rows via ssot:reindex', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', false);

    $proyecto = Proyecto::factory()->create(['slug' => 'erp']);
    Documento::query()->create([
        'proyecto_id' => $proyecto->id,
        'archivo' => 'obsoleto.md',
        'ruta_relativa' => 'erp/obsoleto.md',
        'titulo' => 'Obsoleto',
        'tipo' => 'contexto',
        'tags' => ['obsoleto'],
        'hash_sha256' => str_repeat('a', 64),
        'tamano_bytes' => 10,
        'total_lineas' => 1,
        'contenido_texto' => '# Obsoleto',
    ]);

    $diskDir = Storage::disk('ssot')->path('erp');
    File::ensureDirectoryExists($diskDir);
    File::put($diskDir.DIRECTORY_SEPARATOR.'reglas-negocio.md', "# Reglas ERP\n\nValidar RFC.");

    $this->artisan('ssot:reindex')
        ->expectsOutputToContain('Reindexación híbrida SSOT completada.')
        ->assertSuccessful();

    expect(Documento::query()->where('ruta_relativa', 'erp/obsoleto.md')->exists())->toBeFalse();
    expect(Documento::query()->where('ruta_relativa', 'erp/reglas-negocio.md')->exists())->toBeTrue();
});
