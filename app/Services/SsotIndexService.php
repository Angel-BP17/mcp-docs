<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Documento;
use App\Models\Proyecto;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SsotIndexService
{
    private ?bool $tableExists = null;

    /**
     * Indexa o actualiza un documento Markdown en la base de datos manteniendo el archivo .md como SSOT.
     */
    public function upsertDocument(
        string $proyectoSlug,
        string $archivo,
        string $contenido,
        int $tamanoBytes,
        CarbonImmutable $ultimaModificacion,
    ): void {
        if (! $this->isAvailable()) {
            return;
        }

        $proyecto = $this->resolveOrCreateProyecto($proyectoSlug);
        $rutaRelativa = "{$proyectoSlug}/{$archivo}";
        $hash = hash('sha256', $contenido);
        $lineCount = $contenido === '' ? 0 : substr_count($contenido, "\n") + 1;

        $existing = Documento::query()
            ->where('ruta_relativa', $rutaRelativa)
            ->first(['id', 'hash_sha256', 'tamano_bytes']);

        if ($existing !== null && $existing->hash_sha256 === $hash && $existing->tamano_bytes === $tamanoBytes) {
            return;
        }

        Documento::query()->updateOrCreate(
            ['ruta_relativa' => $rutaRelativa],
            [
                'proyecto_id' => $proyecto->id,
                'archivo' => $archivo,
                'titulo' => $this->extractTitle($contenido, $archivo),
                'tipo' => $this->inferDocumentType($archivo, $contenido),
                'tags' => $this->extractTags($archivo, $contenido),
                'hash_sha256' => $hash,
                'tamano_bytes' => $tamanoBytes,
                'total_lineas' => $lineCount,
                'ultima_modificacion_at' => $ultimaModificacion,
                'contenido_texto' => $contenido,
            ]
        );
    }

    /**
     * Elimina el registro del índice cuando un archivo .md es borrado del disco.
     */
    public function deleteDocument(string $proyectoSlug, string $archivo): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        Documento::query()
            ->where('ruta_relativa', "{$proyectoSlug}/{$archivo}")
            ->delete();
    }

    /**
     * Elimina todos los registros indexados pertenecientes a un proyecto eliminado.
     */
    public function deleteProjectDocuments(string $proyectoSlug): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        $proyecto = Proyecto::query()->where('slug', $proyectoSlug)->first(['id']);

        if ($proyecto !== null) {
            Documento::query()->where('proyecto_id', $proyecto->id)->delete();
        }
    }

    /**
     * Pre-filtra documentos candidatos usando el índice de base de datos (GIN FTS en PostgreSQL).
     *
     * @return list<array{proyecto: string, archivo: string}>|null
     */
    public function findCandidateDocuments(string $query, ?string $proyectoFiltro, bool $caseSensitive): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $builder = Documento::query()
            ->join('proyectos', 'proyectos.id', '=', 'documentos.proyecto_id')
            ->select(['proyectos.slug as proyecto_slug', 'documentos.archivo as archivo']);

        if ($proyectoFiltro !== null) {
            $builder->whereRaw('LOWER(proyectos.slug) = ?', [Str::lower($proyectoFiltro)]);
        }

        $driver = DB::getDriverName();

        if ($driver === 'pgsql' && ! $caseSensitive) {
            $builder->where(static function ($subQuery) use ($query): void {
                $subQuery->whereRaw(
                    "to_tsvector('spanish', coalesce(documentos.titulo, '') || ' ' || documentos.contenido_texto) @@ plainto_tsquery('spanish', ?)",
                    [$query]
                )->orWhere('documentos.contenido_texto', 'ILIKE', '%'.$query.'%');
            });
        } elseif ($caseSensitive && $driver === 'sqlite') {
            $builder->whereRaw('instr(documentos.contenido_texto, ?) > 0', [$query]);
        } else {
            $builder->whereRaw('LOWER(documentos.contenido_texto) LIKE ?', ['%'.Str::lower($query).'%']);
        }

        return $builder
            ->orderBy('proyectos.slug')
            ->orderBy('documentos.archivo')
            ->get()
            ->map(static fn ($row): array => [
                'proyecto' => (string) $row->proyecto_slug,
                'archivo' => (string) $row->archivo,
            ])
            ->all();
    }

    /**
     * Extrae el primer encabezado H1 del Markdown como título legible.
     */
    public function extractTitle(string $contenido, string $fallbackFilename): string
    {
        if (preg_match('/^#\s+(.+)$/m', $contenido, $matches) === 1) {
            return Str::limit(trim($matches[1]), 175, '');
        }

        return Str::headline(pathinfo($fallbackFilename, PATHINFO_FILENAME));
    }

    /**
     * Clasifica automáticamente si el documento corresponde a un skill o contexto documental.
     */
    public function inferDocumentType(string $archivo, string $contenido): string
    {
        $lowerName = Str::lower($archivo);

        if (
            str_contains($lowerName, 'skill')
            || preg_match('/^---\s*\R.*?^name:\s*[a-z0-9-]+/ms', $contenido) === 1
        ) {
            return 'skill';
        }

        return 'contexto';
    }

    /**
     * Extrae etiquetas básicas desde encabezados de dominio o nombre de archivo para indexación JSONB.
     *
     * @return list<string>
     */
    public function extractTags(string $archivo, string $contenido): array
    {
        $tags = [];
        $stem = Str::lower(pathinfo($archivo, PATHINFO_FILENAME));

        foreach (explode('-', $stem) as $part) {
            $clean = trim($part);
            if (strlen($clean) >= 3) {
                $tags[] = $clean;
            }
        }

        if (preg_match('/^---\s*\R.*?^tags:\s*\[([^\]]+)\]/ms', $contenido, $matches) === 1) {
            foreach (explode(',', $matches[1]) as $rawTag) {
                $clean = Str::lower(trim($rawTag, " \t\n\r\0\x0B\"'"));
                if ($clean !== '') {
                    $tags[] = $clean;
                }
            }
        }

        return array_values(array_unique(array_slice($tags, 0, 12)));
    }

    private function resolveOrCreateProyecto(string $slug): Proyecto
    {
        return Proyecto::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'nombre' => Str::headline($slug),
                'descripcion' => 'Proyecto indexado automáticamente desde el almacenamiento SSOT.',
            ]
        );
    }

    private function isAvailable(): bool
    {
        if ($this->tableExists !== null) {
            return $this->tableExists;
        }

        try {
            $this->tableExists = Schema::hasTable('proyectos') && Schema::hasTable('documentos');
        } catch (QueryException) {
            $this->tableExists = false;
        }

        return $this->tableExists;
    }
}
