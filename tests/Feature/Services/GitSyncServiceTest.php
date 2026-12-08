<?php

declare(strict_types=1);

use App\Enums\AccionDocumento;
use App\Services\GitSyncService;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

it('skips git commands when ssot git sync is disabled', function (): void {
    Storage::fake('ssot');
    Process::fake();
    config()->set('ssot.git.enabled', false);

    $service = app(GitSyncService::class);
    $result = $service->syncChange(AccionDocumento::Creado, 'ecommerce', 'api-contratos.md');

    expect($result['enabled'])->toBeFalse();
    expect($result['committed'])->toBeFalse();
    Process::assertNothingRan();
});

it('initializes git stages commits and pushes when enabled with remote url', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', true);
    config()->set('ssot.git.remote_url', 'git@github.com:org/ssot-vault.git');
    config()->set('ssot.git.branch', 'main');
    config()->set('ssot.git.user_name', 'SSOT Bot');
    config()->set('ssot.git.user_email', 'bot@ssot.dev');

    Process::fake(function (PendingProcess $process) {
        $cmd = $process->command;

        if ($cmd === ['git', 'remote', 'get-url', 'origin']) {
            return Process::result(errorOutput: 'No such remote', exitCode: 2);
        }

        if ($cmd === ['git', 'status', '--porcelain', '--', 'ecommerce/api-contratos.md']) {
            return Process::result(output: "A  ecommerce/api-contratos.md\n");
        }

        if ($cmd === ['git', 'rev-parse', '--short', 'HEAD']) {
            return Process::result(output: "a1b2c3d\n");
        }

        return Process::result();
    });

    $service = app(GitSyncService::class);
    $result = $service->syncChange(
        AccionDocumento::Creado,
        'ecommerce',
        'api-contratos.md',
        'contrato inicial de pagos'
    );

    expect($result)->toMatchArray([
        'enabled' => true,
        'committed' => true,
        'pushed' => true,
        'commit_hash' => 'a1b2c3d',
        'commit_message' => 'docs(ecommerce): crear api-contratos.md - contrato inicial de pagos',
        'branch' => 'main',
    ]);

    Process::assertRan(['git', 'init', '-b', 'main']);
    Process::assertRan(['git', 'remote', 'add', 'origin', 'git@github.com:org/ssot-vault.git']);
    Process::assertRan(['git', 'add', '-A', '--', 'ecommerce/api-contratos.md']);
    Process::assertRan(['git', 'commit', '-m', 'docs(ecommerce): crear api-contratos.md - contrato inicial de pagos']);
    Process::assertRan(['git', 'push', '-u', 'origin', 'main']);
});

it('preserves local commit state when git push fails', function (): void {
    Storage::fake('ssot');
    config()->set('ssot.git.enabled', true);
    config()->set('ssot.git.remote_url', 'git@github.com:org/ssot-vault.git');
    config()->set('ssot.git.branch', 'main');

    Process::fake(function (PendingProcess $process) {
        $cmd = $process->command;

        if ($cmd === ['git', 'status', '--porcelain', '--', 'erp/arquitectura.md']) {
            return Process::result(output: "M  erp/arquitectura.md\n");
        }

        if ($cmd === ['git', 'rev-parse', '--short', 'HEAD']) {
            return Process::result(output: "f9e8d7c\n");
        }

        if ($cmd === ['git', 'push', '-u', 'origin', 'main']) {
            return Process::result(errorOutput: 'Permission denied (publickey).', exitCode: 128);
        }

        return Process::result();
    });

    $service = app(GitSyncService::class);
    $result = $service->syncChange(AccionDocumento::Reemplazado, 'erp', 'arquitectura.md');

    expect($result['committed'])->toBeTrue();
    expect($result['pushed'])->toBeFalse();
    expect($result['commit_hash'])->toBe('f9e8d7c');
    expect($result['message'])->toContain('Permission denied (publickey).');
});
