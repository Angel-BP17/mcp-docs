<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionDocumento;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GitSyncService
{
    /**
     * Verifica si la sincronización automática con Git está habilitada.
     */
    public function isEnabled(): bool
    {
        return (bool) config('ssot.git.enabled', false);
    }

    /**
     * Ejecuta git add, git commit y git push para un cambio en un documento SSOT.
     *
     * @return array{
     *     enabled: bool,
     *     committed: bool,
     *     pushed: bool,
     *     commit_hash: string|null,
     *     commit_message: string|null,
     *     branch: string,
     *     message: string
     * }
     */
    public function syncChange(
        AccionDocumento $accion,
        string $proyecto,
        string $archivo,
        ?string $detalle = null,
    ): array {
        $branch = $this->branch();

        if (! $this->isEnabled()) {
            return [
                'enabled' => false,
                'committed' => false,
                'pushed' => false,
                'commit_hash' => null,
                'commit_message' => null,
                'branch' => $branch,
                'message' => 'Sincronización Git deshabilitada (SSOT_GIT_ENABLED=false).',
            ];
        }

        $timeout = max(5, (int) config('ssot.git.timeout', 30));

        try {
            /** @var array{enabled: bool, committed: bool, pushed: bool, commit_hash: string|null, commit_message: string|null, branch: string, message: string} $result */
            $result = Cache::lock('ssot-git-sync-lock', $timeout + 10)->block(10, function () use ($accion, $proyecto, $archivo, $detalle, $branch, $timeout): array {
                return $this->executeGitPipeline($accion, $proyecto, $archivo, $detalle, $branch, $timeout);
            });

            return $result;
        } catch (Throwable $exception) {
            Log::error('Error inesperado durante la sincronización Git de SSOT.', [
                'proyecto' => $proyecto,
                'archivo' => $archivo,
                'accion' => $accion->value,
                'error' => $exception->getMessage(),
            ]);

            return [
                'enabled' => true,
                'committed' => false,
                'pushed' => false,
                'commit_hash' => null,
                'commit_message' => null,
                'branch' => $branch,
                'message' => 'El archivo se procesó localmente, pero falló la sincronización Git: '.$exception->getMessage(),
            ];
        }
    }

    /**
     * Sincroniza en Git operaciones a nivel de directorio de proyecto (renombrado o eliminación).
     *
     * @param  list<string>  $relativePaths
     * @return array{
     *     enabled: bool,
     *     committed: bool,
     *     pushed: bool,
     *     commit_hash: string|null,
     *     commit_message: string|null,
     *     branch: string,
     *     message: string
     * }
     */
    public function syncPaths(array $relativePaths, string $commitMessage): array
    {
        $branch = $this->branch();

        if (! $this->isEnabled() || $relativePaths === []) {
            return [
                'enabled' => false,
                'committed' => false,
                'pushed' => false,
                'commit_hash' => null,
                'commit_message' => null,
                'branch' => $branch,
                'message' => 'Sincronización Git deshabilitada (SSOT_GIT_ENABLED=false).',
            ];
        }

        $timeout = max(5, (int) config('ssot.git.timeout', 30));

        try {
            /** @var array{enabled: bool, committed: bool, pushed: bool, commit_hash: string|null, commit_message: string|null, branch: string, message: string} $result */
            $result = Cache::lock('ssot-git-sync-lock', $timeout + 10)->block(10, function () use ($relativePaths, $commitMessage, $branch, $timeout): array {
                $repoPath = $this->repositoryPath();
                File::ensureDirectoryExists($repoPath);

                if (! is_dir($repoPath.DIRECTORY_SEPARATOR.'.git')) {
                    $initResult = $this->runGit($repoPath, ['git', 'init', '-b', $branch], $timeout);

                    if ($initResult->failed()) {
                        return $this->failureResult($branch, 'No fue posible inicializar el repositorio Git local.', $initResult);
                    }
                }

                $this->runGit($repoPath, ['git', 'config', 'user.name', $this->userName()], $timeout);
                $this->runGit($repoPath, ['git', 'config', 'user.email', $this->userEmail()], $timeout);

                $remoteUrl = $this->remoteUrl();

                if ($remoteUrl !== '') {
                    $this->configureOriginRemote($repoPath, $remoteUrl, $timeout);
                }

                $addResult = $this->runGit($repoPath, ['git', 'add', '-A', '--', ...$relativePaths], $timeout);

                if ($addResult->failed()) {
                    return $this->failureResult($branch, 'Falló git add para el directorio del proyecto.', $addResult);
                }

                $statusResult = $this->runGit($repoPath, ['git', 'status', '--porcelain', '--', ...$relativePaths], $timeout);

                if ($statusResult->successful() && trim($statusResult->output()) === '') {
                    return [
                        'enabled' => true,
                        'committed' => false,
                        'pushed' => false,
                        'commit_hash' => null,
                        'commit_message' => null,
                        'branch' => $branch,
                        'message' => 'Sin diferencias pendientes para confirmar en Git.',
                    ];
                }

                $commitResult = $this->runGit($repoPath, ['git', 'commit', '-m', $commitMessage], $timeout);

                if ($commitResult->failed()) {
                    return $this->failureResult($branch, 'Falló git commit.', $commitResult, $commitMessage);
                }

                $revParse = $this->runGit($repoPath, ['git', 'rev-parse', '--short', 'HEAD'], $timeout);
                $commitHash = $revParse->successful() ? (trim($revParse->output()) ?: null) : null;

                if ($remoteUrl === '') {
                    return [
                        'enabled' => true,
                        'committed' => true,
                        'pushed' => false,
                        'commit_hash' => $commitHash,
                        'commit_message' => $commitMessage,
                        'branch' => $branch,
                        'message' => 'Commit registrado localmente.',
                    ];
                }

                $pushResult = $this->runGit($repoPath, ['git', 'push', '-u', 'origin', $branch], $timeout);

                return [
                    'enabled' => true,
                    'committed' => true,
                    'pushed' => $pushResult->successful(),
                    'commit_hash' => $commitHash,
                    'commit_message' => $commitMessage,
                    'branch' => $branch,
                    'message' => $pushResult->successful()
                        ? 'Cambios sincronizados exitosamente con el repositorio remoto.'
                        : 'Commit local creado, pero falló git push al remoto.',
                ];
            });

            return $result;
        } catch (Throwable $exception) {
            Log::error('Error en sincronización Git de directorios SSOT.', [
                'paths' => $relativePaths,
                'error' => $exception->getMessage(),
            ]);

            return [
                'enabled' => true,
                'committed' => false,
                'pushed' => false,
                'commit_hash' => null,
                'commit_message' => null,
                'branch' => $branch,
                'message' => 'Error al sincronizar con Git: '.$exception->getMessage(),
            ];
        }
    }

    /**
     * Ejecuta la secuencia completa de comandos Git dentro del directorio SSOT.
     *
     * @return array{
     *     enabled: bool,
     *     committed: bool,
     *     pushed: bool,
     *     commit_hash: string|null,
     *     commit_message: string|null,
     *     branch: string,
     *     message: string
     * }
     */
    private function executeGitPipeline(
        AccionDocumento $accion,
        string $proyecto,
        string $archivo,
        ?string $detalle,
        string $branch,
        int $timeout,
    ): array {
        $repoPath = $this->repositoryPath();
        File::ensureDirectoryExists($repoPath);

        if (! is_dir($repoPath.DIRECTORY_SEPARATOR.'.git')) {
            $initResult = $this->runGit($repoPath, ['git', 'init', '-b', $branch], $timeout);

            if ($initResult->failed()) {
                return $this->failureResult($branch, 'No fue posible inicializar el repositorio Git local.', $initResult);
            }
        }

        $this->runGit($repoPath, ['git', 'config', 'user.name', $this->userName()], $timeout);
        $this->runGit($repoPath, ['git', 'config', 'user.email', $this->userEmail()], $timeout);

        $remoteUrl = $this->remoteUrl();

        if ($remoteUrl !== '') {
            $this->configureOriginRemote($repoPath, $remoteUrl, $timeout);
        }

        $relativePath = "{$proyecto}/{$archivo}";
        $addResult = $this->runGit($repoPath, ['git', 'add', '-A', '--', $relativePath], $timeout);

        if ($addResult->failed()) {
            return $this->failureResult($branch, "Falló git add para '{$relativePath}'.", $addResult);
        }

        $statusResult = $this->runGit($repoPath, ['git', 'status', '--porcelain', '--', $relativePath], $timeout);

        if ($statusResult->successful() && trim($statusResult->output()) === '') {
            return [
                'enabled' => true,
                'committed' => false,
                'pushed' => false,
                'commit_hash' => null,
                'commit_message' => null,
                'branch' => $branch,
                'message' => 'Sin diferencias pendientes para confirmar en Git.',
            ];
        }

        $commitMessage = $this->buildCommitMessage($accion, $proyecto, $archivo, $detalle);
        $commitResult = $this->runGit($repoPath, ['git', 'commit', '-m', $commitMessage], $timeout);

        if ($commitResult->failed()) {
            return $this->failureResult($branch, 'Falló git commit al registrar el cambio.', $commitResult, $commitMessage);
        }

        $revParse = $this->runGit($repoPath, ['git', 'rev-parse', '--short', 'HEAD'], $timeout);
        $commitHash = $revParse->successful() ? trim($revParse->output()) : null;
        $commitHash = $commitHash !== '' ? $commitHash : null;

        if ($remoteUrl === '') {
            return [
                'enabled' => true,
                'committed' => true,
                'pushed' => false,
                'commit_hash' => $commitHash,
                'commit_message' => $commitMessage,
                'branch' => $branch,
                'message' => 'Commit registrado localmente (SSOT_GIT_REMOTE_URL no configurado).',
            ];
        }

        $pushResult = $this->runGit($repoPath, ['git', 'push', '-u', 'origin', $branch], $timeout);

        if ($pushResult->failed()) {
            $errorDetail = trim($pushResult->errorOutput() ?: $pushResult->output());

            Log::error('Falló git push del repositorio SSOT.', [
                'proyecto' => $proyecto,
                'archivo' => $archivo,
                'branch' => $branch,
                'commit_hash' => $commitHash,
                'error' => $errorDetail,
            ]);

            return [
                'enabled' => true,
                'committed' => true,
                'pushed' => false,
                'commit_hash' => $commitHash,
                'commit_message' => $commitMessage,
                'branch' => $branch,
                'message' => 'Commit local creado, pero falló git push al remoto: '.$errorDetail,
            ];
        }

        return [
            'enabled' => true,
            'committed' => true,
            'pushed' => true,
            'commit_hash' => $commitHash,
            'commit_message' => $commitMessage,
            'branch' => $branch,
            'message' => 'Cambios versionados y enviados exitosamente al repositorio remoto.',
        ];
    }

    /**
     * Configura o actualiza el remoto origin cuando SSOT_GIT_REMOTE_URL está definido.
     */
    private function configureOriginRemote(string $repoPath, string $remoteUrl, int $timeout): void
    {
        $currentRemote = $this->runGit($repoPath, ['git', 'remote', 'get-url', 'origin'], $timeout);

        if ($currentRemote->failed()) {
            $this->runGit($repoPath, ['git', 'remote', 'add', 'origin', $remoteUrl], $timeout);

            return;
        }

        if (trim($currentRemote->output()) !== $remoteUrl) {
            $this->runGit($repoPath, ['git', 'remote', 'set-url', 'origin', $remoteUrl], $timeout);
        }
    }

    /**
     * Construye un mensaje de commit semántico y descriptivo.
     */
    public function buildCommitMessage(
        AccionDocumento $accion,
        string $proyecto,
        string $archivo,
        ?string $detalle = null,
    ): string {
        $verbo = match ($accion) {
            AccionDocumento::Creado => 'crear',
            AccionDocumento::Reemplazado => 'actualizar',
            AccionDocumento::Anexado => 'anexar en',
            AccionDocumento::Eliminado => 'eliminar',
        };

        $mensaje = "docs({$proyecto}): {$verbo} {$archivo}";

        if ($detalle !== null && trim($detalle) !== '') {
            $detalleLimpio = preg_replace('/[\r\n]+/', ' ', trim($detalle)) ?? '';

            if ($detalleLimpio !== '') {
                $mensaje .= ' - '.$detalleLimpio;
            }
        }

        return $mensaje;
    }

    /**
     * Ejecuta un comando Git de forma segura sin interpolación de shell.
     *
     * @param  list<string>  $command
     */
    private function runGit(string $repoPath, array $command, int $timeout): ProcessResult
    {
        return Process::path($repoPath)
            ->timeout($timeout)
            ->env([
                'GIT_TERMINAL_PROMPT' => '0',
            ])
            ->run($command);
    }

    /**
     * Formatea y registra en logs un fallo de comando Git.
     *
     * @return array{
     *     enabled: bool,
     *     committed: bool,
     *     pushed: bool,
     *     commit_hash: null,
     *     commit_message: string|null,
     *     branch: string,
     *     message: string
     * }
     */
    private function failureResult(
        string $branch,
        string $contextMessage,
        ProcessResult $result,
        ?string $commitMessage = null,
    ): array {
        $detail = trim($result->errorOutput() ?: $result->output());

        Log::error($contextMessage, [
            'branch' => $branch,
            'exit_code' => $result->exitCode(),
            'error' => $detail,
        ]);

        return [
            'enabled' => true,
            'committed' => false,
            'pushed' => false,
            'commit_hash' => null,
            'commit_message' => $commitMessage,
            'branch' => $branch,
            'message' => $detail !== '' ? "{$contextMessage} ({$detail})" : $contextMessage,
        ];
    }

    private function repositoryPath(): string
    {
        $disk = (string) config('ssot.disk', 'ssot');

        return rtrim(Storage::disk($disk)->path(''), '/\\');
    }

    private function branch(): string
    {
        $branch = trim((string) config('ssot.git.branch', 'main'));

        return $branch !== '' ? $branch : 'main';
    }

    private function remoteUrl(): string
    {
        return trim((string) config('ssot.git.remote_url', ''));
    }

    private function userName(): string
    {
        $name = trim((string) config('ssot.git.user_name', 'SSOT MCP Bot'));

        return $name !== '' ? $name : 'SSOT MCP Bot';
    }

    private function userEmail(): string
    {
        $email = trim((string) config('ssot.git.user_email', 'ssot-bot@example.com'));

        return $email !== '' ? $email : 'ssot-bot@example.com';
    }
}
