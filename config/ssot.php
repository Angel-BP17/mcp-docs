<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Disco de Almacenamiento SSOT
    |--------------------------------------------------------------------------
    |
    | Nombre del disco definido en config/filesystems.php donde se almacenarán
    | los documentos Markdown organizados por proyecto:
    | storage/app/ssot/{proyecto}/{archivo}.md
    |
    */

    'disk' => env('SSOT_DISK', 'ssot'),

    /*
    |--------------------------------------------------------------------------
    | Límites de Seguridad de Documentos
    |--------------------------------------------------------------------------
    */

    'max_file_size_kb' => (int) env('SSOT_MAX_FILE_SIZE_KB', 2048),

    /*
    |--------------------------------------------------------------------------
    | Sincronización Automática con Git
    |--------------------------------------------------------------------------
    |
    | Cuando SSOT_GIT_ENABLED=true, cada creación, modificación o eliminación
    | de un documento Markdown ejecutará automáticamente git add, git commit
    | y (si SSOT_GIT_REMOTE_URL está definido) git push al repositorio remoto.
    |
    */

    'git' => [
        'enabled' => (bool) env('SSOT_GIT_ENABLED', false),
        'remote_url' => (string) env('SSOT_GIT_REMOTE_URL', ''),
        'branch' => (string) env('SSOT_GIT_BRANCH', 'main'),
        'user_name' => (string) env('SSOT_GIT_USER_NAME', 'SSOT MCP Bot'),
        'user_email' => (string) env('SSOT_GIT_USER_EMAIL', 'ssot-bot@example.com'),
        'timeout' => (int) env('SSOT_GIT_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cuenta Administradora Inicial (Seeder)
    |--------------------------------------------------------------------------
    */

    'admin' => [
        'name' => (string) env('SSOT_ADMIN_NAME', 'Administrador SSOT'),
        'email' => (string) env('SSOT_ADMIN_EMAIL', 'admin@ssot.local'),
        'password' => (string) env('SSOT_ADMIN_PASSWORD', 'password'),
    ],

];
