<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionDocumento;
use App\Enums\ModoGuardado;
use App\Exceptions\SsotDocumentNotFoundException;
use App\Exceptions\SsotPathException;
use App\Models\Documento;
use App\Models\Proyecto;
use Carbon\CarbonImmutable;
use DirectoryIterator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SplFileObject;

class SsotStorageService
{
    public function __construct(
        private readonly GitSyncService $gitSync,
        private readonly SsotIndexService $indexService,
    ) {}

    /**
     * Lista los proyectos disponibles en storage/app/ssot y sus documentos Markdown.
     *
     * @return array{
     *     total_proyectos: int,
     *     total_documentos: int,
     *     filtro_proyecto: string|null,
     *     proyectos: list<array{
     *         proyecto: string,
     *         total_documentos: int,
     *         documentos: list<array{
     *             archivo: string,
     *             ruta_relativa: string,
     *             uri_recurso: string,
     *             tamano_bytes: int,
     *             tamano_legible: string,
     *             ultima_modificacion: string
     *         }>
     *     }>
     * }
     */
    /**
     * @param  list<string>|null  $allowedProjects
     */
    public function listProjectsAndDocs(?string $proyectoFiltro = null, ?array $allowedProjects = null): array
    {
        $rootPath = $this->ensureRootDirectory();
        $normalizedFilter = null;

        if ($proyectoFiltro !== null && trim($proyectoFiltro) !== '') {
            $normalizedFilter = $this->normalizeProjectIdentifier($proyectoFiltro);
        }

        $projectNames = $this->filterAllowedProjects(
            $this->discoverProjectDirectories($rootPath, $normalizedFilter),
            $allowedProjects
        );
        $projects = [];
        $totalDocuments = 0;

        foreach ($projectNames as $projectName) {
            $projectPath = $this->resolveSafeDirectoryPath($rootPath, $projectName);
            $documents = $this->listMarkdownFilesInProject($projectName, $projectPath);
            $docCount = count($documents);
            $totalDocuments += $docCount;

            $projects[] = [
                'proyecto' => $projectName,
                'total_documentos' => $docCount,
                'documentos' => $documents,
            ];
        }

        return [
            'total_proyectos' => count($projects),
            'total_documentos' => $totalDocuments,
            'filtro_proyecto' => $normalizedFilter,
            'proyectos' => $projects,
        ];
    }

    /**
     * Lee el contenido completo y la metadata de un documento Markdown específico.
     *
     * @return array{
     *     proyecto: string,
     *     archivo: string,
     *     ruta_relativa: string,
     *     uri_recurso: string,
     *     tamano_bytes: int,
     *     ultima_modificacion: string,
     *     total_lineas: int,
     *     contenido: string
     * }
     */
    public function readDocument(string $proyecto, string $archivo): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeFile = $this->normalizeFilenameIdentifier($archivo);
        $filePath = $this->resolveSafeFilePath($rootPath, $safeProject, $safeFile);

        if (! is_file($filePath)) {
            throw new SsotDocumentNotFoundException(
                "No existe el documento '{$safeFile}' dentro del proyecto '{$safeProject}'."
            );
        }

        $content = File::get($filePath);
        $sizeBytes = (int) filesize($filePath);
        $lastModified = CarbonImmutable::createFromTimestamp((int) filemtime($filePath))->toIso8601String();
        $lineCount = $content === '' ? 0 : substr_count($content, "\n") + 1;

        $safeFolder = str_contains($safeFile, '/') ? dirname($safeFile) : '.';

        return [
            'proyecto' => $safeProject,
            'archivo' => $safeFile,
            'carpeta' => ($safeFolder !== '.' && $safeFolder !== '') ? $safeFolder : null,
            'ruta_relativa' => "{$safeProject}/{$safeFile}",
            'uri_recurso' => "ssot://{$safeProject}/{$safeFile}",
            'tamano_bytes' => $sizeBytes,
            'ultima_modificacion' => $lastModified,
            'total_lineas' => $lineCount,
            'contenido' => $content,
        ];
    }

    /**
     * Busca texto literal o expresiones regulares línea por línea en los archivos Markdown.
     *
     * @return array{
     *     consulta: string,
     *     es_regex: bool,
     *     sensible_mayusculas: bool,
     *     filtro_proyecto: string|null,
     *     archivos_analizados: int,
     *     total_coincidencias: int,
     *     truncado: bool,
     *     coincidencias: list<array{
     *         proyecto: string,
     *         archivo: string,
     *         ruta_relativa: string,
     *         uri_recurso: string,
     *         linea: int,
     *         texto_linea: string,
     *         contexto: list<string>
     *     }>
     * }
     */
    /**
     * @param  list<string>|null  $allowedProjects
     */
    public function searchInDocs(
        string $consulta,
        bool $esRegex = false,
        ?string $proyectoFiltro = null,
        bool $sensibleMayusculas = false,
        int $limite = 50,
        ?array $allowedProjects = null,
    ): array {
        $trimmedQuery = trim($consulta);

        if ($trimmedQuery === '') {
            throw new InvalidArgumentException('El término de búsqueda no puede estar vacío.');
        }

        $limiteEfectivo = max(1, min(200, $limite));
        $pattern = $this->compileSearchPattern($trimmedQuery, $esRegex, $sensibleMayusculas);

        $rootPath = $this->ensureRootDirectory();
        $normalizedFilter = null;

        if ($proyectoFiltro !== null && trim($proyectoFiltro) !== '') {
            $normalizedFilter = $this->normalizeProjectIdentifier($proyectoFiltro);
        }

        $projectNames = $this->filterAllowedProjects(
            $this->discoverProjectDirectories($rootPath, $normalizedFilter),
            $allowedProjects
        );
        $matches = [];
        $filesScanned = 0;
        $truncated = false;

        $candidates = ! $esRegex
            ? $this->indexService->findCandidateDocuments($trimmedQuery, $normalizedFilter, $sensibleMayusculas)
            : null;

        if ($candidates !== null && $allowedProjects !== null) {
            $allowedLookup = array_flip(array_map(static fn (string $slug): string => Str::lower($slug), $allowedProjects));
            $candidates = array_values(array_filter(
                $candidates,
                static fn (array $candidate): bool => isset($allowedLookup[Str::lower($candidate['proyecto'])])
            ));
        }

        if ($candidates !== null && ($candidates !== [] || Documento::query()->exists())) {
            foreach ($candidates as $candidate) {
                $filePath = $this->resolveSafeFilePath($rootPath, $candidate['proyecto'], $candidate['archivo']);

                if (! is_file($filePath)) {
                    continue;
                }

                $filesScanned++;

                $fileMatches = $this->searchSingleFile(
                    filePath: $filePath,
                    proyecto: $candidate['proyecto'],
                    archivo: $candidate['archivo'],
                    pattern: $pattern,
                    remainingLimit: $limiteEfectivo - count($matches) + 1,
                );

                foreach ($fileMatches as $match) {
                    if (count($matches) >= $limiteEfectivo) {
                        $truncated = true;

                        break 2;
                    }

                    $matches[] = $match;
                }
            }
        } else {
            foreach ($projectNames as $projectName) {
                $projectPath = $this->resolveSafeDirectoryPath($rootPath, $projectName);
                $fileNames = $this->discoverMarkdownFilenames($projectPath);

                foreach ($fileNames as $fileName) {
                    $filePath = $this->resolveSafeFilePath($rootPath, $projectName, $fileName);
                    $filesScanned++;

                    $fileMatches = $this->searchSingleFile(
                        filePath: $filePath,
                        proyecto: $projectName,
                        archivo: $fileName,
                        pattern: $pattern,
                        remainingLimit: $limiteEfectivo - count($matches) + 1,
                    );

                    foreach ($fileMatches as $match) {
                        if (count($matches) >= $limiteEfectivo) {
                            $truncated = true;

                            break 3;
                        }

                        $matches[] = $match;
                    }
                }
            }
        }

        return [
            'consulta' => $trimmedQuery,
            'es_regex' => $esRegex,
            'sensible_mayusculas' => $sensibleMayusculas,
            'filtro_proyecto' => $normalizedFilter,
            'archivos_analizados' => $filesScanned,
            'total_coincidencias' => count($matches),
            'truncado' => $truncated,
            'coincidencias' => $matches,
        ];
    }

    /**
     * Crea o actualiza un documento Markdown sanitizando nombres y ejecutando sincronización Git.
     *
     * @return array{
     *     accion: string,
     *     modo: string,
     *     proyecto: string,
     *     archivo: string,
     *     ruta_relativa: string,
     *     uri_recurso: string,
     *     tamano_bytes: int,
     *     ultima_modificacion: string,
     *     git: array{
     *         enabled: bool,
     *         committed: bool,
     *         pushed: bool,
     *         commit_hash: string|null,
     *         commit_message: string|null,
     *         branch: string,
     *         message: string
     *     }
     * }
     */
    public function saveDocument(
        string $proyecto,
        string $archivo,
        string $contenido,
        ModoGuardado $modo = ModoGuardado::Reemplazar,
        ?string $mensajeCommit = null,
    ): array {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->sanitizeProjectName($proyecto);
        $safeFile = $this->sanitizeMarkdownFilename($archivo);

        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);
        File::ensureDirectoryExists($projectDir);

        $filePath = $this->resolveSafeFilePath($rootPath, $safeProject, $safeFile);
        File::ensureDirectoryExists(dirname($filePath));
        $existed = is_file($filePath);

        if ($modo === ModoGuardado::Anexar && $existed) {
            $existingContent = File::get($filePath);
            $separator = ($existingContent === '' || str_ends_with($existingContent, "\n")) ? '' : "\n";
            $finalContent = $existingContent.$separator.$contenido;
            $accion = AccionDocumento::Anexado;
        } else {
            $finalContent = $contenido;
            $accion = $existed ? AccionDocumento::Reemplazado : AccionDocumento::Creado;
        }

        $this->assertContentWithinSizeLimit($finalContent);

        File::put($filePath, $finalContent, lock: true);
        clearstatcache(true, $filePath);

        $sizeBytes = (int) filesize($filePath);
        $modifiedAt = CarbonImmutable::createFromTimestamp((int) filemtime($filePath));
        $lastModified = $modifiedAt->toIso8601String();

        $this->indexService->upsertDocument(
            proyectoSlug: $safeProject,
            archivo: $safeFile,
            contenido: $finalContent,
            tamanoBytes: $sizeBytes,
            ultimaModificacion: $modifiedAt,
        );

        $gitResult = $this->gitSync->syncChange($accion, $safeProject, $safeFile, $mensajeCommit);

        return [
            'accion' => $accion->value,
            'modo' => $modo->value,
            'proyecto' => $safeProject,
            'archivo' => $safeFile,
            'ruta_relativa' => "{$safeProject}/{$safeFile}",
            'uri_recurso' => "ssot://{$safeProject}/{$safeFile}",
            'tamano_bytes' => $sizeBytes,
            'ultima_modificacion' => $lastModified,
            'git' => $gitResult,
        ];
    }

    /**
     * Elimina un documento Markdown obsoleto y registra la eliminación en Git.
     *
     * @return array{
     *     accion: string,
     *     proyecto: string,
     *     archivo: string,
     *     ruta_relativa: string,
     *     git: array{
     *         enabled: bool,
     *         committed: bool,
     *         pushed: bool,
     *         commit_hash: string|null,
     *         commit_message: string|null,
     *         branch: string,
     *         message: string
     *     }
     * }
     */
    public function deleteDocument(string $proyecto, string $archivo, ?string $motivo = null): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeFile = $this->normalizeFilenameIdentifier($archivo);
        $filePath = $this->resolveSafeFilePath($rootPath, $safeProject, $safeFile);

        if (! is_file($filePath)) {
            throw new SsotDocumentNotFoundException(
                "No se puede eliminar: el documento '{$safeFile}' no existe en el proyecto '{$safeProject}'."
            );
        }

        File::delete($filePath);

        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);
        $currentDir = dirname($filePath);

        while ($currentDir !== $projectDir && is_dir($currentDir) && $this->isDirectoryEmpty($currentDir)) {
            @rmdir($currentDir);
            $currentDir = dirname($currentDir);
        }

        if (is_dir($projectDir) && $this->isDirectoryEmpty($projectDir)) {
            @rmdir($projectDir);
        }

        $this->indexService->deleteDocument($safeProject, $safeFile);

        $gitResult = $this->gitSync->syncChange(AccionDocumento::Eliminado, $safeProject, $safeFile, $motivo);

        return [
            'accion' => AccionDocumento::Eliminado->value,
            'proyecto' => $safeProject,
            'archivo' => $safeFile,
            'ruta_relativa' => "{$safeProject}/{$safeFile}",
            'git' => $gitResult,
        ];
    }

    /**
     * Lista todas las carpetas (incluidas carpetas vacías y ancestros) dentro de un proyecto.
     *
     * @return list<string>
     */
    public function listFolders(string $proyecto): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);

        if (! is_dir($projectDir)) {
            return [];
        }

        $realProjectPath = realpath($projectDir);

        if ($realProjectPath === false) {
            return [];
        }

        $folders = [];
        $directoryIterator = new \RecursiveDirectoryIterator(
            $realProjectPath,
            \FilesystemIterator::SKIP_DOTS
        );
        $filterIterator = new \RecursiveCallbackFilterIterator(
            $directoryIterator,
            static function (\SplFileInfo $current): bool {
                if ($current->isLink() || ! $current->isDir()) {
                    return false;
                }

                return ! str_starts_with($current->getFilename(), '.');
            }
        );
        $iterator = new \RecursiveIteratorIterator(
            $filterIterator,
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if (! $item instanceof \SplFileInfo || ! $item->isDir()) {
                continue;
            }

            $relative = ltrim(substr($item->getPathname(), strlen($realProjectPath)), '/\\');
            $normalized = str_replace('\\', '/', $relative);

            if ($normalized !== '') {
                $folders[$normalized] = $normalized;
            }
        }

        $folderList = array_values($folders);
        sort($folderList, SORT_NATURAL | SORT_FLAG_CASE);

        return $folderList;
    }

    /**
     * Crea una carpeta física dentro del directorio del proyecto SSOT.
     *
     * @return array{proyecto: string, carpeta: string}
     */
    public function createFolder(string $proyecto, string $carpeta): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeFolder = $this->sanitizeFolderPath($carpeta);

        if ($safeFolder === '') {
            throw new SsotPathException('Debes indicar un nombre válido para la carpeta.');
        }

        $folderDir = $this->resolveSafeFolderPath($rootPath, $safeProject, $safeFolder);

        if (is_dir($folderDir) || file_exists($folderDir)) {
            throw new SsotPathException(
                "Ya existe la carpeta '{$safeFolder}' en el proyecto '{$safeProject}'."
            );
        }

        File::ensureDirectoryExists($folderDir);

        return [
            'proyecto' => $safeProject,
            'carpeta' => $safeFolder,
        ];
    }

    /**
     * Mueve un documento Markdown hacia otra carpeta (o a la raíz si carpetaDestino está vacío).
     *
     * @return array{
     *     proyecto: string,
     *     archivo: string,
     *     archivo_anterior: string,
     *     carpeta: string|null,
     *     git: array<string, mixed>|null
     * }
     */
    public function moveDocument(string $proyecto, string $archivo, ?string $carpetaDestino): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeOld = $this->normalizeFilenameIdentifier($archivo);
        $destFolder = $this->sanitizeFolderPath($carpetaDestino ?? '');

        $basename = str_contains($safeOld, '/')
            ? substr($safeOld, strrpos($safeOld, '/') + 1)
            : $safeOld;
        $newFile = $destFolder === '' ? $basename : "{$destFolder}/{$basename}";

        $oldPath = $this->resolveSafeFilePath($rootPath, $safeProject, $safeOld);

        if (! is_file($oldPath)) {
            throw new SsotDocumentNotFoundException(
                "No existe el documento '{$safeOld}' dentro del proyecto '{$safeProject}'."
            );
        }

        if ($newFile === $safeOld) {
            return [
                'proyecto' => $safeProject,
                'archivo' => $newFile,
                'archivo_anterior' => $safeOld,
                'carpeta' => $destFolder !== '' ? $destFolder : null,
                'git' => null,
            ];
        }

        if (strlen($newFile) > 180) {
            throw new SsotPathException('La ruta resultante del archivo excede el máximo de 180 caracteres.');
        }

        $destPath = $this->resolveSafeFilePath($rootPath, $safeProject, $newFile);

        if (is_file($destPath)) {
            throw new SsotPathException(
                "Ya existe '{$newFile}' en el proyecto '{$safeProject}'."
            );
        }

        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);

        File::ensureDirectoryExists(dirname($destPath));
        File::move($oldPath, $destPath);
        $this->cleanupEmptyParents(dirname($oldPath), $projectDir);
        $this->reindexMovedDocument($safeProject, $safeOld, $newFile, $destPath);

        $gitResult = $this->gitSync->syncPaths(
            [$safeProject],
            "docs({$safeProject}): mover {$safeOld} a {$newFile}"
        );

        return [
            'proyecto' => $safeProject,
            'archivo' => $newFile,
            'archivo_anterior' => $safeOld,
            'carpeta' => $destFolder !== '' ? $destFolder : null,
            'git' => $gitResult,
        ];
    }

    /**
     * Renombra o mueve una carpeta completa dentro de un proyecto y sincroniza índice y Git en un commit.
     *
     * @return array{
     *     carpeta_anterior: string,
     *     carpeta: string,
     *     archivos_movidos: int,
     *     git: array<string, mixed>
     * }
     */
    public function renameFolder(string $proyecto, string $carpeta, string $nuevaRuta): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $src = $this->normalizeFolderPath($carpeta);
        $dest = $this->sanitizeFolderPath($nuevaRuta);

        if ($dest === '') {
            throw new SsotPathException('La carpeta destino es obligatoria.');
        }

        if ($dest === $src) {
            throw new SsotPathException('La nueva ruta de la carpeta debe ser diferente a la actual.');
        }

        if (str_starts_with($dest.'/', $src.'/')) {
            throw new SsotPathException('No puedes mover una carpeta dentro de sí misma.');
        }

        $srcDir = $this->resolveSafeFolderPath($rootPath, $safeProject, $src);

        if (! is_dir($srcDir)) {
            throw new SsotDocumentNotFoundException(
                "No existe la carpeta '{$src}' dentro del proyecto '{$safeProject}'."
            );
        }

        $destDir = $this->resolveSafeFolderPath($rootPath, $safeProject, $dest);

        if (is_dir($destDir) || file_exists($destDir)) {
            throw new SsotPathException(
                "Ya existe la carpeta '{$dest}' en el proyecto '{$safeProject}'."
            );
        }

        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);
        $prefix = "{$src}/";
        $affected = array_values(array_filter(
            $this->discoverMarkdownFilenames($projectDir),
            static fn (string $file): bool => str_starts_with($file, $prefix)
        ));

        File::ensureDirectoryExists(dirname($destDir));
        File::moveDirectory($srcDir, $destDir);
        $this->cleanupEmptyParents(dirname($srcDir), $projectDir);

        foreach ($affected as $oldFile) {
            $newFile = $dest.substr($oldFile, strlen($src));
            $fullPath = $this->resolveSafeFilePath($rootPath, $safeProject, $newFile);
            $this->reindexMovedDocument($safeProject, $oldFile, $newFile, $fullPath);
        }

        $gitResult = $this->gitSync->syncPaths(
            [$safeProject],
            "docs({$safeProject}): mover carpeta {$src} a {$dest}"
        );

        return [
            'carpeta_anterior' => $src,
            'carpeta' => $dest,
            'archivos_movidos' => count($affected),
            'git' => $gitResult,
        ];
    }

    /**
     * Elimina una carpeta completa con sus documentos dentro de un proyecto y sincroniza índice y Git.
     *
     * @return array{
     *     carpeta: string,
     *     archivos_eliminados: int,
     *     git: array<string, mixed>
     * }
     */
    public function deleteFolder(string $proyecto, string $carpeta): array
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeFolder = $this->normalizeFolderPath($carpeta);
        $folderDir = $this->resolveSafeFolderPath($rootPath, $safeProject, $safeFolder);

        if (! is_dir($folderDir)) {
            throw new SsotDocumentNotFoundException(
                "No existe la carpeta '{$safeFolder}' dentro del proyecto '{$safeProject}'."
            );
        }

        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);
        $prefix = "{$safeFolder}/";
        $affected = array_values(array_filter(
            $this->discoverMarkdownFilenames($projectDir),
            static fn (string $file): bool => str_starts_with($file, $prefix)
        ));

        File::deleteDirectory($folderDir);
        $this->cleanupEmptyParents(dirname($folderDir), $projectDir);

        foreach ($affected as $file) {
            $this->indexService->deleteDocument($safeProject, $file);
        }

        $gitResult = $this->gitSync->syncPaths(
            [$safeProject],
            "docs({$safeProject}): eliminar carpeta {$safeFolder}"
        );

        return [
            'carpeta' => $safeFolder,
            'archivos_eliminados' => count($affected),
            'git' => $gitResult,
        ];
    }

    /**
     * Lista el historial de commits Git de un documento Markdown.
     *
     * @return list<array{
     *     commit_hash: string,
     *     short_hash: string,
     *     author: string,
     *     date: string,
     *     message: string
     * }>
     */
    public function getDocumentHistory(string $proyecto, string $archivo, int $limit = 20): array
    {
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeFile = $this->normalizeFilenameIdentifier($archivo);

        return $this->gitSync->history($safeProject, $safeFile, $limit);
    }

    /**
     * Obtiene la información, diff y contenido de un documento en un commit específico.
     *
     * @return array{
     *     commit_hash: string,
     *     short_hash: string,
     *     author: string,
     *     date: string,
     *     message: string,
     *     diff: string,
     *     contenido: string|null
     * }
     */
    public function getDocumentRevision(string $proyecto, string $archivo, string $commitHash): array
    {
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeFile = $this->normalizeFilenameIdentifier($archivo);
        $revision = $this->gitSync->revision($safeProject, $safeFile, $commitHash);

        if ($revision === null) {
            throw new SsotDocumentNotFoundException(
                "No se encontró la revisión '{$commitHash}' para '{$safeFile}' en '{$safeProject}'."
            );
        }

        return $revision;
    }

    /**
     * Restaura el contenido de un documento Markdown a partir de un commit específico.
     *
     * @return array<string, mixed>
     */
    public function restoreDocumentRevision(string $proyecto, string $archivo, string $commitHash): array
    {
        $revision = $this->getDocumentRevision($proyecto, $archivo, $commitHash);

        if ($revision['contenido'] === null) {
            throw new SsotDocumentNotFoundException(
                "El commit '{$revision['short_hash']}' no contiene contenido restaurable para '{$archivo}'."
            );
        }

        return $this->saveDocument(
            proyecto: $proyecto,
            archivo: $archivo,
            contenido: $revision['contenido'],
            modo: ModoGuardado::Reemplazar,
            mensajeCommit: "restaurar versión {$revision['short_hash']}",
        );
    }

    /**
     * Sincroniza bidireccionalmente las carpetas existentes en storage/app/ssot hacia la tabla proyectos.
     */
    public function syncDiskProjectsToDatabase(?int $userId = null): void
    {
        $rootPath = $this->ensureRootDirectory();
        $diskSlugs = $this->discoverProjectDirectories($rootPath, null);

        if ($diskSlugs === []) {
            return;
        }

        $existingSlugs = Proyecto::query()
            ->whereIn('slug', $diskSlugs)
            ->pluck('slug')
            ->map(static fn (string $slug): string => Str::lower($slug))
            ->all();

        $existingLookup = array_flip($existingSlugs);

        foreach ($diskSlugs as $slug) {
            if (isset($existingLookup[Str::lower($slug)])) {
                continue;
            }

            Proyecto::query()->create([
                'nombre' => Str::headline($slug),
                'slug' => $slug,
                'descripcion' => 'Proyecto sincronizado automáticamente desde el repositorio SSOT.',
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * Crea el directorio físico de un proyecto dentro de storage/app/ssot/{slug}.
     */
    public function ensureProjectDirectory(string $slug): string
    {
        $rootPath = $this->ensureRootDirectory();
        $safeProject = $this->sanitizeProjectName($slug);
        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeProject, allowNonExistent: true);

        File::ensureDirectoryExists($projectDir);

        return $safeProject;
    }

    /**
     * Inicializa los cuatro documentos base de contexto para un proyecto recién creado.
     */
    public function initializeBaseDocuments(Proyecto $proyecto): void
    {
        $stackTexto = $proyecto->stack ?: 'Backend API, Frontend Web, App Móvil y Cliente de Escritorio';
        $descripcionTexto = $proyecto->descripcion ?: 'Documentación centralizada de Fuente Única de la Verdad (SSOT).';

        $plantillas = [
            'arquitectura.md' => "# Arquitectura — {$proyecto->nombre}\n\n## Descripción General\n{$descripcionTexto}\n\n## Aplicaciones y Stack\n- {$stackTexto}\n\n## Principios Arquitectónicos\n- Este repositorio SSOT actúa como contrato único entre todas las capas del sistema.\n",
            'api-contratos.md' => "# Contratos de API — {$proyecto->nombre}\n\n## Convenciones Generales\n- **Formato:** JSON (`application/json`)\n- **Autenticación:** `Authorization: Bearer <token>`\n\n## Endpoints\n\n### `GET /api/v1/health`\nVerifica la disponibilidad del servicio.\n",
            'modelos-datos.md' => "# Modelos de Datos — {$proyecto->nombre}\n\n## Entidades Principales\nDocumenta aquí las tablas, DTOs compartidos, tipos, nulabilidad y estados/enums del dominio.\n",
            'reglas-negocio.md' => "# Reglas de Negocio — {$proyecto->nombre}\n\n## Invariantes del Dominio\nDocumenta aquí las validaciones transversales, flujos críticos y permisos por rol.\n",
        ];

        foreach ($plantillas as $archivo => $contenido) {
            $this->saveDocument(
                proyecto: $proyecto->slug,
                archivo: $archivo,
                contenido: $contenido,
                modo: ModoGuardado::Reemplazar,
                mensajeCommit: 'inicialización base del proyecto',
            );
        }
    }

    /**
     * Renombra la carpeta física de un proyecto en storage/app/ssot y versiona el cambio en Git.
     */
    public function renameProjectDirectory(string $oldSlug, string $newSlug): void
    {
        $safeOld = $this->normalizeProjectIdentifier($oldSlug);
        $safeNew = $this->sanitizeProjectName($newSlug);

        if ($safeOld === $safeNew) {
            return;
        }

        $rootPath = $this->ensureRootDirectory();
        $oldDir = $this->resolveSafeDirectoryPath($rootPath, $safeOld, allowNonExistent: true);
        $newDir = $this->resolveSafeDirectoryPath($rootPath, $safeNew, allowNonExistent: true);

        if (is_dir($newDir)) {
            throw new SsotPathException("Ya existe una carpeta SSOT con el identificador '{$safeNew}'.");
        }

        if (is_dir($oldDir)) {
            File::moveDirectory($oldDir, $newDir);
            $this->gitSync->syncPaths([$safeOld, $safeNew], "docs({$safeNew}): renombrar proyecto desde {$safeOld}");
        } else {
            File::ensureDirectoryExists($newDir);
        }

        $proyecto = Proyecto::query()->where('slug', $safeOld)->first(['id']);

        if ($proyecto !== null) {
            foreach (Documento::query()->where('proyecto_id', $proyecto->id)->get(['id', 'archivo']) as $doc) {
                $doc->update(['ruta_relativa' => "{$safeNew}/{$doc->archivo}"]);
            }
        }
    }

    /**
     * Elimina el directorio completo de un proyecto y sus archivos Markdown sincronizando con Git.
     */
    public function deleteProjectDirectory(string $slug): void
    {
        $safeSlug = $this->normalizeProjectIdentifier($slug);
        $rootPath = $this->ensureRootDirectory();
        $projectDir = $this->resolveSafeDirectoryPath($rootPath, $safeSlug, allowNonExistent: true);

        if (is_dir($projectDir)) {
            File::deleteDirectory($projectDir);
            $this->gitSync->syncPaths([$safeSlug], "docs({$safeSlug}): eliminar proyecto completo");
        }

        $this->indexService->deleteProjectDocuments($safeSlug);
    }

    /**
     * Reindexa todos los archivos .md en storage/app/ssot hacia la tabla documentos y limpia huérfanos.
     *
     * @return array{proyectos: int, documentos_indexados: int, huerfanos_eliminados: int}
     */
    public function reindexAllFromDisk(?int $userId = null): array
    {
        $this->syncDiskProjectsToDatabase($userId);

        $rootPath = $this->ensureRootDirectory();
        $projectNames = $this->discoverProjectDirectories($rootPath, null);
        $activeRoutes = [];
        $indexedCount = 0;

        foreach ($projectNames as $projectName) {
            $projectPath = $this->resolveSafeDirectoryPath($rootPath, $projectName);
            $fileNames = $this->discoverMarkdownFilenames($projectPath);

            foreach ($fileNames as $fileName) {
                $filePath = $this->resolveSafeFilePath($rootPath, $projectName, $fileName);
                $content = File::get($filePath);
                $sizeBytes = (int) filesize($filePath);
                $modifiedAt = CarbonImmutable::createFromTimestamp((int) filemtime($filePath));

                $this->indexService->upsertDocument(
                    proyectoSlug: $projectName,
                    archivo: $fileName,
                    contenido: $content,
                    tamanoBytes: $sizeBytes,
                    ultimaModificacion: $modifiedAt,
                );

                $activeRoutes[] = "{$projectName}/{$fileName}";
                $indexedCount++;
            }
        }

        $orphansDeleted = $activeRoutes === []
            ? Documento::query()->delete()
            : Documento::query()->whereNotIn('ruta_relativa', $activeRoutes)->delete();

        return [
            'proyectos' => count($projectNames),
            'documentos_indexados' => $indexedCount,
            'huerfanos_eliminados' => $orphansDeleted,
        ];
    }

    /**
     * Actualiza un documento de contexto permitiendo opcionalmente renombrar el archivo .md.
     *
     * @return array<string, mixed>
     */
    public function updateOrRenameDocument(
        string $proyecto,
        string $archivoActual,
        string $nuevoArchivo,
        string $contenido,
        ModoGuardado $modo = ModoGuardado::Reemplazar,
        ?string $mensajeCommit = null,
    ): array {
        $safeProject = $this->normalizeProjectIdentifier($proyecto);
        $safeOldFile = $this->normalizeFilenameIdentifier($archivoActual);
        $safeNewFile = $this->sanitizeMarkdownFilename($nuevoArchivo);

        if (strcasecmp($safeOldFile, $safeNewFile) !== 0) {
            $rootPath = $this->ensureRootDirectory();
            $newPath = $this->resolveSafeFilePath($rootPath, $safeProject, $safeNewFile);

            if (is_file($newPath)) {
                throw new SsotPathException("Ya existe un archivo llamado '{$safeNewFile}' en el proyecto '{$safeProject}'.");
            }

            $saved = $this->saveDocument(
                proyecto: $safeProject,
                archivo: $safeNewFile,
                contenido: $contenido,
                modo: ModoGuardado::Reemplazar,
                mensajeCommit: $mensajeCommit ?? "renombrado desde {$safeOldFile}",
            );

            $oldPath = $this->resolveSafeFilePath($rootPath, $safeProject, $safeOldFile);

            if (is_file($oldPath)) {
                $this->deleteDocument($safeProject, $safeOldFile, "renombrado a {$safeNewFile}");
            }

            return $saved;
        }

        return $this->saveDocument(
            proyecto: $safeProject,
            archivo: $safeNewFile,
            contenido: $contenido,
            modo: $modo,
            mensajeCommit: $mensajeCommit,
        );
    }

    /**
     * Sanitiza un nombre de proyecto para operaciones de escritura tras verificar ausencia de Path Traversal.
     */
    public function sanitizeProjectName(string $rawProject): string
    {
        $this->assertNoTraversalSegments($rawProject, 'proyecto');

        $ascii = Str::lower(Str::ascii(trim($rawProject)));
        $sanitized = preg_replace('/[^a-z0-9_-]+/', '-', $ascii) ?? '';
        $sanitized = preg_replace('/-+/', '-', $sanitized) ?? '';
        $sanitized = trim($sanitized, '-_');

        if ($sanitized === '' || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $sanitized)) {
            throw new SsotPathException(
                'El nombre del proyecto no es válido tras sanitizar. Usa letras, números, guiones o guiones bajos (máximo 64 caracteres).'
            );
        }

        return $sanitized;
    }

    /**
     * Sanitiza un nombre de archivo (con subcarpetas opcionales) garantizando extensión .md y bloqueando Path Traversal.
     */
    public function sanitizeMarkdownFilename(string $rawFilename): string
    {
        $this->assertNoTraversalSegments($rawFilename, 'archivo', allowNestedSubdirs: true);

        $trimmed = trim($rawFilename);
        $segments = explode('/', $trimmed);
        $rawBasename = array_pop($segments);

        $sanitizedFolders = [];

        foreach ($segments as $folder) {
            $sanitizedFolder = $this->sanitizeFolderSegment($folder);
            $sanitizedFolders[] = $sanitizedFolder;
        }

        if (preg_match('/\.md$/i', $rawBasename) === 1) {
            $stem = substr($rawBasename, 0, -3);
        } else {
            $detectedExtension = pathinfo($rawBasename, PATHINFO_EXTENSION);

            if ($detectedExtension !== '' && ! preg_match('/^[0-9]+$/', $detectedExtension)) {
                throw new SsotPathException(
                    "Extensión '.{$detectedExtension}' no permitida. Solo se admiten documentos Markdown (.md)."
                );
            }

            $stem = $rawBasename;
        }

        $ascii = Str::lower(Str::ascii($stem));
        $sanitizedStem = preg_replace('/[^a-z0-9._-]+/', '-', $ascii) ?? '';
        $sanitizedStem = preg_replace('/-+/', '-', $sanitizedStem) ?? '';
        $sanitizedStem = preg_replace('/\.{2,}/', '.', $sanitizedStem) ?? '';
        $sanitizedStem = trim($sanitizedStem, '.-_');

        if ($sanitizedStem === '' || ! preg_match('/^[a-z0-9][a-z0-9._-]{0,115}$/', $sanitizedStem)) {
            throw new SsotPathException(
                'El nombre del archivo no es válido. Usa letras, números, guiones o puntos (máximo 120 caracteres).'
            );
        }

        $relativePath = implode('/', [...$sanitizedFolders, "{$sanitizedStem}.md"]);

        if (strlen($relativePath) > 180) {
            throw new SsotPathException('La ruta relativa del archivo excede el máximo de 180 caracteres.');
        }

        return $relativePath;
    }

    /**
     * Valida estrictamente un identificador de proyecto existente sin permitir Path Traversal.
     */
    public function normalizeProjectIdentifier(string $rawProject): string
    {
        $this->assertNoTraversalSegments($rawProject, 'proyecto');

        $trimmed = trim($rawProject);

        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/', $trimmed)) {
            throw new SsotPathException(
                "Identificador de proyecto inválido: '{$trimmed}'. Solo se permiten caracteres alfanuméricos, guiones y guiones bajos."
            );
        }

        return $trimmed;
    }

    /**
     * Valida estrictamente un nombre de archivo Markdown existente (con subcarpetas opcionales).
     */
    public function normalizeFilenameIdentifier(string $rawFilename): string
    {
        $this->assertNoTraversalSegments($rawFilename, 'archivo', allowNestedSubdirs: true);

        $trimmed = trim($rawFilename);
        $segments = explode('/', $trimmed);
        $rawBasename = array_pop($segments);

        foreach ($segments as $folder) {
            if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/', $folder)) {
                throw new SsotPathException(
                    "Carpeta inválida: '{$folder}'. Solo se permiten letras, números, guiones y guiones bajos."
                );
            }
        }

        if (preg_match('/\.md$/i', $rawBasename) !== 1) {
            $detectedExtension = pathinfo($rawBasename, PATHINFO_EXTENSION);

            if ($detectedExtension !== '' && ! preg_match('/^[0-9]+$/', $detectedExtension)) {
                throw new SsotPathException(
                    "Extensión '.{$detectedExtension}' no permitida. Solo se admiten documentos Markdown (.md)."
                );
            }

            $rawBasename .= '.md';
        } else {
            $rawBasename = substr($rawBasename, 0, -3).'.md';
        }

        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,115}\.md$/', $rawBasename)) {
            throw new SsotPathException(
                "Nombre de archivo inválido: '{$rawBasename}'. Solo se permiten archivos .md válidos."
            );
        }

        $relativePath = implode('/', [...$segments, $rawBasename]);

        if (strlen($relativePath) > 180) {
            throw new SsotPathException('La ruta relativa del archivo excede el máximo de 180 caracteres.');
        }

        return $relativePath;
    }

    /**
     * Valida estrictamente una ruta de carpeta existente sin permitir Path Traversal.
     */
    public function normalizeFolderPath(string $raw): string
    {
        $this->assertNoTraversalSegments($raw, 'carpeta', allowNestedSubdirs: true);

        $trimmed = trim($raw);

        if (strlen($trimmed) > 150) {
            throw new SsotPathException('La ruta de la carpeta excede el máximo de 150 caracteres.');
        }

        foreach (explode('/', $trimmed) as $segment) {
            if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/', $segment)) {
                throw new SsotPathException(
                    "Carpeta inválida: '{$segment}'. Solo se permiten letras, números, guiones y guiones bajos."
                );
            }
        }

        return $trimmed;
    }

    /**
     * Sanitiza una ruta de carpeta destino (devuelve cadena vacía para la raíz).
     */
    public function sanitizeFolderPath(string $raw): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '') {
            return '';
        }

        $this->assertNoTraversalSegments($trimmed, 'carpeta', allowNestedSubdirs: true);

        $segments = array_map(
            fn (string $segment): string => $this->sanitizeFolderSegment($segment),
            explode('/', $trimmed)
        );

        $result = implode('/', $segments);

        if (strlen($result) > 150) {
            throw new SsotPathException('La ruta de la carpeta excede el máximo de 150 caracteres.');
        }

        return $result;
    }

    /**
     * Sanitiza un segmento de subcarpeta a formato seguro kebab-case.
     */
    private function sanitizeFolderSegment(string $folder): string
    {
        $ascii = Str::lower(Str::ascii(trim($folder)));
        $sanitized = preg_replace('/[^a-z0-9_-]+/', '-', $ascii) ?? '';
        $sanitized = preg_replace('/-+/', '-', $sanitized) ?? '';
        $sanitized = trim($sanitized, '-_');

        if ($sanitized === '' || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $sanitized)) {
            throw new SsotPathException(
                "Nombre de carpeta inválido: '{$folder}'. Usa letras, números o guiones."
            );
        }

        return $sanitized;
    }

    /**
     * Detecta y rechaza explícitamente secuencias de Path Traversal, separadores inseguros y archivos ocultos.
     */
    private function assertNoTraversalSegments(string $input, string $fieldName, bool $allowNestedSubdirs = false): void
    {
        if (str_contains($input, "\0") || preg_match('/[\x00-\x1F\x7F]/', $input) === 1) {
            throw new SsotPathException("El parámetro '{$fieldName}' contiene caracteres de control no permitidos.");
        }

        $trimmed = trim($input);

        if ($trimmed === '') {
            throw new SsotPathException("El parámetro '{$fieldName}' no puede estar vacío.");
        }

        if (
            str_contains($trimmed, '..')
            || str_contains($trimmed, '\\')
            || str_starts_with($trimmed, '.')
            || str_contains($trimmed, ':')
        ) {
            throw new SsotPathException(
                "Ruta rechazada por seguridad en '{$fieldName}': no se permiten rutas relativas ('..') ni archivos ocultos."
            );
        }

        if (! $allowNestedSubdirs) {
            if (str_contains($trimmed, '/')) {
                throw new SsotPathException(
                    "Ruta rechazada por seguridad en '{$fieldName}': no se permiten subdirectorios."
                );
            }

            return;
        }

        if (str_starts_with($trimmed, '/') || str_ends_with($trimmed, '/') || str_contains($trimmed, '//')) {
            throw new SsotPathException(
                "Ruta rechazada por seguridad en '{$fieldName}': formato de subcarpeta inválido."
            );
        }

        foreach (explode('/', $trimmed) as $segment) {
            if ($segment === '' || str_starts_with($segment, '.')) {
                throw new SsotPathException(
                    "Ruta rechazada por seguridad en '{$fieldName}': no se permiten carpetas ni archivos ocultos."
                );
            }
        }
    }

    /**
     * Asegura que el directorio raíz de SSOT exista y devuelve su ruta absoluta canónica.
     */
    private function ensureRootDirectory(): string
    {
        $disk = (string) config('ssot.disk', 'ssot');
        $rawRoot = rtrim(Storage::disk($disk)->path(''), '/\\');

        File::ensureDirectoryExists($rawRoot);

        $realRoot = realpath($rawRoot);

        if ($realRoot === false) {
            throw new SsotPathException('No fue posible resolver el directorio raíz de almacenamiento SSOT.');
        }

        return $realRoot;
    }

    /**
     * Resuelve y verifica que el directorio del proyecto permanezca confinado dentro de la raíz SSOT.
     */
    private function resolveSafeDirectoryPath(string $canonicalRoot, string $safeProject, bool $allowNonExistent = false): string
    {
        $candidate = $canonicalRoot.DIRECTORY_SEPARATOR.$safeProject;

        if (is_dir($candidate) || file_exists($candidate)) {
            $realCandidate = realpath($candidate);

            if ($realCandidate === false || ! $this->isPathInsideRoot($canonicalRoot, $realCandidate)) {
                throw new SsotPathException('Acceso denegado fuera del directorio confinado SSOT.');
            }

            return $realCandidate;
        }

        if (! $allowNonExistent && ! is_dir($candidate)) {
            return $candidate;
        }

        return $candidate;
    }

    /**
     * Resuelve y verifica que la ruta final del archivo Markdown permanezca confinada dentro de la raíz SSOT.
     */
    private function resolveSafeFolderPath(string $canonicalRoot, string $safeProject, string $safeFolder): string
    {
        $projectDir = $this->resolveSafeDirectoryPath($canonicalRoot, $safeProject, allowNonExistent: true);
        $candidate = $projectDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $safeFolder);

        if (is_dir($candidate) || file_exists($candidate)) {
            if (is_link($candidate)) {
                throw new SsotPathException('No se permiten enlaces simbólicos dentro del repositorio SSOT.');
            }

            $realCandidate = realpath($candidate);

            if ($realCandidate === false || ! $this->isPathInsideRoot($canonicalRoot, $realCandidate)) {
                throw new SsotPathException('Acceso denegado fuera del contenedor SSOT.');
            }

            return $realCandidate;
        }

        $parentDir = dirname($candidate);

        if (is_dir($parentDir)) {
            if (is_link($parentDir)) {
                throw new SsotPathException('No se permiten enlaces simbólicos dentro del repositorio SSOT.');
            }

            $realParent = realpath($parentDir);

            if ($realParent === false || ! $this->isPathInsideRoot($canonicalRoot, $realParent)) {
                throw new SsotPathException('Acceso denegado fuera del contenedor SSOT.');
            }
        }

        return $candidate;
    }

    private function resolveSafeFilePath(string $canonicalRoot, string $safeProject, string $safeFile): string
    {
        $projectDir = $this->resolveSafeDirectoryPath($canonicalRoot, $safeProject, allowNonExistent: true);
        $relativeFilePath = str_replace('/', DIRECTORY_SEPARATOR, $safeFile);
        $candidateFile = $projectDir.DIRECTORY_SEPARATOR.$relativeFilePath;

        if (is_dir($projectDir)) {
            $realProjectDir = realpath($projectDir);

            if ($realProjectDir === false || ! $this->isPathInsideRoot($canonicalRoot, $realProjectDir)) {
                throw new SsotPathException('Acceso denegado al directorio del proyecto.');
            }
        }

        $parentDir = dirname($candidateFile);

        if (is_dir($parentDir)) {
            if (is_link($parentDir)) {
                throw new SsotPathException('No se permiten enlaces simbólicos dentro del repositorio SSOT.');
            }

            $realParent = realpath($parentDir);

            if ($realParent === false || ! $this->isPathInsideRoot($canonicalRoot, $realParent)) {
                throw new SsotPathException('Acceso denegado fuera del contenedor SSOT.');
            }
        }

        if (file_exists($candidateFile)) {
            if (is_link($candidateFile)) {
                throw new SsotPathException('No se permiten enlaces simbólicos dentro del repositorio SSOT.');
            }

            $realFile = realpath($candidateFile);

            if ($realFile === false || ! $this->isPathInsideRoot($canonicalRoot, $realFile)) {
                throw new SsotPathException('Acceso denegado fuera del contenedor SSOT.');
            }

            return $realFile;
        }

        return $candidateFile;
    }

    private function isPathInsideRoot(string $canonicalRoot, string $targetPath): bool
    {
        $rootWithSeparator = rtrim($canonicalRoot, '/\\').DIRECTORY_SEPARATOR;

        if (! str_starts_with($targetPath, $rootWithSeparator)) {
            return false;
        }

        $relative = substr($targetPath, strlen($rootWithSeparator));

        return ! str_starts_with($relative, '.');
    }

    /**
     * @return list<string>
     */
    private function discoverProjectDirectories(string $canonicalRoot, ?string $normalizedFilter): array
    {
        $projects = [];

        foreach (new DirectoryIterator($canonicalRoot) as $item) {
            if ($item->isDot() || ! $item->isDir() || $item->isLink()) {
                continue;
            }

            $name = $item->getFilename();

            if (str_starts_with($name, '.')) {
                continue;
            }

            if ($normalizedFilter !== null && strcasecmp($name, $normalizedFilter) !== 0) {
                continue;
            }

            $projects[] = $name;
        }

        sort($projects, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($projects);
    }

    /**
     * @return list<string>
     */
    private function discoverMarkdownFilenames(string $projectPath): array
    {
        if (! is_dir($projectPath)) {
            return [];
        }

        $realProjectPath = realpath($projectPath);

        if ($realProjectPath === false) {
            return [];
        }

        $files = [];
        $directoryIterator = new \RecursiveDirectoryIterator(
            $realProjectPath,
            \FilesystemIterator::SKIP_DOTS
        );
        $filterIterator = new \RecursiveCallbackFilterIterator(
            $directoryIterator,
            static function (\SplFileInfo $current): bool {
                if ($current->isLink()) {
                    return false;
                }

                return ! str_starts_with($current->getFilename(), '.');
            }
        );
        $iterator = new \RecursiveIteratorIterator($filterIterator);

        foreach ($iterator as $item) {
            if (! $item instanceof \SplFileInfo || ! $item->isFile()) {
                continue;
            }

            if (preg_match('/\.md$/i', $item->getFilename()) !== 1) {
                continue;
            }

            $relative = ltrim(substr($item->getPathname(), strlen($realProjectPath)), '/\\');
            $files[] = str_replace('\\', '/', $relative);
        }

        sort($files, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($files);
    }

    /**
     * @return list<array{
     *     archivo: string,
     *     ruta_relativa: string,
     *     uri_recurso: string,
     *     tamano_bytes: int,
     *     tamano_legible: string,
     *     ultima_modificacion: string
     * }>
     */
    private function listMarkdownFilesInProject(string $projectName, string $projectPath): array
    {
        $filenames = $this->discoverMarkdownFilenames($projectPath);
        $documents = [];

        foreach ($filenames as $filename) {
            $fullPath = $projectPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $filename);
            $sizeBytes = (int) filesize($fullPath);
            $mtime = (int) filemtime($fullPath);

            $documents[] = [
                'archivo' => $filename,
                'carpeta' => str_contains($filename, '/') ? dirname($filename) : null,
                'ruta_relativa' => "{$projectName}/{$filename}",
                'uri_recurso' => "ssot://{$projectName}/{$filename}",
                'tamano_bytes' => $sizeBytes,
                'tamano_legible' => $this->formatBytes($sizeBytes),
                'ultima_modificacion' => CarbonImmutable::createFromTimestamp($mtime)->toIso8601String(),
            ];
        }

        return $documents;
    }

    /**
     * Compila y valida un patrón PCRE seguro a partir de texto literal o expresión regular.
     */
    private function compileSearchPattern(string $query, bool $isRegex, bool $caseSensitive): string
    {
        if (Str::length($query) > 250) {
            throw new InvalidArgumentException('La consulta de búsqueda excede el límite máximo de 250 caracteres.');
        }

        $body = $isRegex
            ? str_replace("\x01", "\\\x01", $query)
            : preg_quote($query, "\x01");

        $modifiers = $caseSensitive ? 'u' : 'iu';
        $pattern = "\x01{$body}\x01{$modifiers}";

        set_error_handler(static fn (): bool => true);

        try {
            $testResult = preg_match($pattern, '');
        } finally {
            restore_error_handler();
        }

        if ($testResult === false) {
            throw new InvalidArgumentException(
                'La expresión regular proporcionada no es válida. Verifica la sintaxis PCRE o desactiva es_regex para búsqueda literal.'
            );
        }

        return $pattern;
    }

    /**
     * Recorre un archivo línea por línea extrayendo fragmentos coincidentes con contexto inmediato.
     *
     * @return list<array{
     *     proyecto: string,
     *     archivo: string,
     *     ruta_relativa: string,
     *     uri_recurso: string,
     *     linea: int,
     *     texto_linea: string,
     *     contexto: list<string>
     * }>
     */
    private function searchSingleFile(
        string $filePath,
        string $proyecto,
        string $archivo,
        string $pattern,
        int $remainingLimit,
    ): array {
        if (! is_file($filePath) || $remainingLimit <= 0) {
            return [];
        }

        $file = new SplFileObject($filePath, 'r');
        $linesBuffer = [];
        $lineNumber = 0;

        while (! $file->eof()) {
            $rawLine = $file->fgets();

            if ($rawLine === '' && $file->eof()) {
                break;
            }

            $lineNumber++;
            $linesBuffer[$lineNumber] = rtrim($rawLine, "\r\n");
        }

        $results = [];
        $totalLines = count($linesBuffer);

        for ($current = 1; $current <= $totalLines; $current++) {
            $lineText = $linesBuffer[$current];
            $matched = @preg_match($pattern, $lineText);

            if ($matched !== 1) {
                continue;
            }

            $context = [];

            for ($ctxLine = max(1, $current - 1); $ctxLine <= min($totalLines, $current + 1); $ctxLine++) {
                $prefix = $ctxLine === $current ? '>' : ' ';
                $context[] = sprintf('%s L%d: %s', $prefix, $ctxLine, Str::limit($linesBuffer[$ctxLine], 240));
            }

            $results[] = [
                'proyecto' => $proyecto,
                'archivo' => $archivo,
                'ruta_relativa' => "{$proyecto}/{$archivo}",
                'uri_recurso' => "ssot://{$proyecto}/{$archivo}",
                'linea' => $current,
                'texto_linea' => Str::limit(trim($lineText), 300),
                'contexto' => $context,
            ];

            if (count($results) >= $remainingLimit) {
                break;
            }
        }

        return $results;
    }

    private function assertContentWithinSizeLimit(string $content): void
    {
        $maxKilobytes = max(1, (int) config('ssot.max_file_size_kb', 2048));
        $maxBytes = $maxKilobytes * 1024;
        $actualBytes = strlen($content);

        if ($actualBytes > $maxBytes) {
            throw new InvalidArgumentException(
                "El tamaño del documento ({$this->formatBytes($actualBytes)}) supera el límite máximo permitido de {$maxKilobytes} KB."
            );
        }
    }

    private function cleanupEmptyParents(string $startDir, string $projectDir): void
    {
        $realProjectDir = realpath($projectDir) ?: $projectDir;
        $currentDir = $startDir;

        while ($currentDir !== $realProjectDir && $currentDir !== $projectDir && $currentDir !== dirname($currentDir) && is_dir($currentDir)) {
            $realCurrent = realpath($currentDir);

            if ($realCurrent === false || $realCurrent === $realProjectDir || ! $this->isDirectoryEmpty($realCurrent)) {
                break;
            }

            @rmdir($realCurrent);
            $currentDir = dirname($realCurrent);
        }
    }

    private function reindexMovedDocument(string $proyectoSlug, string $oldArchivo, string $newArchivo, string $fullPath): void
    {
        clearstatcache(true, $fullPath);
        $this->indexService->deleteDocument($proyectoSlug, $oldArchivo);
        $this->indexService->upsertDocument(
            proyectoSlug: $proyectoSlug,
            archivo: $newArchivo,
            contenido: File::get($fullPath),
            tamanoBytes: (int) filesize($fullPath),
            ultimaModificacion: CarbonImmutable::createFromTimestamp((int) filemtime($fullPath)),
        );
    }

    private function isDirectoryEmpty(string $dirPath): bool
    {
        foreach (new DirectoryIterator($dirPath) as $item) {
            if (! $item->isDot()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $discoveredProjects
     * @param  list<string>|null  $allowedProjects
     * @return list<string>
     */
    private function filterAllowedProjects(array $discoveredProjects, ?array $allowedProjects): array
    {
        if ($allowedProjects === null) {
            return $discoveredProjects;
        }

        $allowedLookup = array_flip(array_map(static fn (string $slug): string => Str::lower($slug), $allowedProjects));

        return array_values(array_filter(
            $discoveredProjects,
            static fn (string $slug): bool => isset($allowedLookup[Str::lower($slug)])
        ));
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1_048_576) {
            return number_format($bytes / 1024, 1, '.', '').' KB';
        }

        return number_format($bytes / 1_048_576, 2, '.', '').' MB';
    }
}
