<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateMcpTokenCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mcp:create-token
                            {name : Nombre descriptivo del token o cliente IA (ej. cursor-frontend, claude-backend)}
                            {--email= : Correo electrónico del usuario existente al que se asociará el token (por defecto el administrador)}
                            {--abilities=* : Habilidades opcionales de Sanctum asignadas al token}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Genera un Bearer Token de Laravel Sanctum para un usuario existente contra el servidor MCP (/mcp/ssot)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $tokenName = trim((string) $this->argument('name'));
        $rawEmail = trim((string) $this->option('email'));
        $email = $rawEmail !== ''
            ? $rawEmail
            : (string) config('ssot.admin.email', 'admin@ssot.local');

        /** @var array<int, string> $rawAbilities */
        $rawAbilities = (array) $this->option('abilities');
        $abilities = array_values(array_filter(array_map('trim', $rawAbilities), static fn (string $ability): bool => $ability !== ''));

        if ($abilities === []) {
            $abilities = ['*'];
        }

        $validator = Validator::make(
            [
                'name' => $tokenName,
                'email' => $email,
            ],
            [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'string', 'email', 'max:255'],
            ],
            [
                'name.required' => 'Debes indicar un nombre válido para el token.',
                'email.email' => 'El correo proporcionado en --email debe tener un formato válido.',
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error("No existe ningún usuario registrado con el correo '{$email}'.");
            $this->line('  Crea primero el usuario desde el panel web o ejecuta el seeder inicial (php artisan db:seed).');

            return self::FAILURE;
        }

        $newToken = $user->createToken($tokenName, $abilities);

        $this->components->info('Token de acceso MCP generado exitosamente.');
        $this->table(
            ['Propiedad', 'Valor'],
            [
                ['Nombre del Token', $tokenName],
                ['Usuario Asociado', $user->email],
                ['Habilidades', implode(', ', $abilities)],
                ['Bearer Token', $newToken->plainTextToken],
            ]
        );

        $this->line('  <fg=yellow>Importante:</> Guarda este token en un lugar seguro; no volverá a mostrarse en texto plano.');
        $this->line('  <fg=cyan>Header HTTP:</> Authorization: Bearer '.$newToken->plainTextToken);
        $this->newLine();

        return self::SUCCESS;
    }
}
