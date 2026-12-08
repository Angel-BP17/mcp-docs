<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SsotStorageService;
use Illuminate\Console\Command;

class ReindexSsotCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ssot:reindex';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sincroniza e indexa todos los archivos Markdown de storage/app/ssot en la base de datos';

    /**
     * Execute the console command.
     */
    public function handle(SsotStorageService $storage): int
    {
        $resultado = $storage->reindexAllFromDisk();

        $this->components->info('Reindexación híbrida SSOT completada.');
        $this->table(
            ['Métrica', 'Total'],
            [
                ['Proyectos sincronizados', (string) $resultado['proyectos']],
                ['Documentos .md indexados', (string) $resultado['documentos_indexados']],
                ['Registros huérfanos eliminados', (string) $resultado['huerfanos_eliminados']],
            ]
        );

        return self::SUCCESS;
    }
}
