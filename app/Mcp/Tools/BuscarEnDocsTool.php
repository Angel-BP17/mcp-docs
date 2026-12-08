<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Exceptions\SsotPathException;
use App\Models\User;
use App\Services\SsotAccessService;
use App\Services\SsotStorageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('buscar-en-docs')]
#[Title('Buscar en Documentos SSOT')]
#[Description('Busca palabras clave o expresiones regulares dentro de los archivos Markdown (.md) en los proyectos accesibles para el usuario autenticado, devolviendo las líneas coincidentes con su número de línea, contexto y ruta.')]
#[IsReadOnly(true)]
#[IsDestructive(false)]
#[IsIdempotent(true)]
#[IsOpenWorld(false)]
class BuscarEnDocsTool extends Tool
{
    /**
     * Ejecuta la búsqueda eficiente por fragmentos restringida a proyectos accesibles.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response|ResponseFactory
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para buscar en documentos SSOT.');
        }

        $validated = $request->validate(
            [
                'consulta' => ['required', 'string', 'max:250'],
                'proyecto' => ['nullable', 'string', 'max:64'],
                'es_regex' => ['nullable', 'boolean'],
                'sensible_mayusculas' => ['nullable', 'boolean'],
                'limite' => ['nullable', 'integer', 'min:1', 'max:200'],
            ],
            [
                'consulta.required' => 'Debes especificar una palabra clave o patrón en "consulta".',
                'consulta.max' => 'La consulta no puede superar los 250 caracteres.',
                'limite.min' => 'El límite mínimo de resultados es 1.',
                'limite.max' => 'El límite máximo de resultados por búsqueda es 200.',
            ]
        );

        try {
            $allowedProjects = $access->allowedProjectSlugs($user);
            $resultados = $storage->searchInDocs(
                consulta: $validated['consulta'],
                esRegex: (bool) ($validated['es_regex'] ?? false),
                proyectoFiltro: $validated['proyecto'] ?? null,
                sensibleMayusculas: (bool) ($validated['sensible_mayusculas'] ?? false),
                limite: (int) ($validated['limite'] ?? 50),
                allowedProjects: $allowedProjects,
            );

            return Response::structured($resultados);
        } catch (SsotPathException|InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        }
    }

    /**
     * Define el esquema de entrada de la herramienta.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'consulta' => $schema->string()
                ->description('Palabra clave literal o expresión regular PCRE a buscar en los documentos.')
                ->required(),

            'proyecto' => $schema->string()
                ->description('Opcional. Restringe la búsqueda únicamente a la carpeta del proyecto indicado.'),

            'es_regex' => $schema->boolean()
                ->description('Si es true, evalúa "consulta" como expresión regular PCRE; si es false, realiza búsqueda literal.')
                ->default(false),

            'sensible_mayusculas' => $schema->boolean()
                ->description('Si es true, distingue mayúsculas de minúsculas.')
                ->default(false),

            'limite' => $schema->integer()
                ->description('Máximo de fragmentos coincidentes a devolver (1 a 200, por defecto 50).')
                ->default(50),
        ];
    }
}
