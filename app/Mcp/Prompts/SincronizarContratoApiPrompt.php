<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('sincronizar-contrato-api')]
#[Title('Sincronizar Contrato de API con SSOT')]
#[Description('Guía al agente de IA para auditar el código del repositorio local (Backend API, Frontend Web, App Móvil o Cliente de Escritorio), compararlo contra api-contratos.md en el servidor SSOT y publicar o adaptar las diferencias.')]
class SincronizarContratoApiPrompt extends Prompt
{
    /**
     * Genera las instrucciones estructuradas de sincronización contractual para el agente IA.
     *
     * @return array<int, Response>
     */
    public function handle(Request $request): array
    {
        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'rol_repositorio' => ['required', 'string', 'in:backend-api,frontend-web,app-movil,cliente-escritorio'],
                'archivo_contrato' => ['nullable', 'string', 'max:120'],
            ],
            [
                'proyecto.required' => 'Debes indicar el identificador del proyecto en SSOT (ej. "ecommerce-core").',
                'rol_repositorio.required' => 'Debes especificar el rol del repositorio actual: backend-api, frontend-web, app-movil o cliente-escritorio.',
                'rol_repositorio.in' => 'El parámetro "rol_repositorio" debe ser uno de: backend-api, frontend-web, app-movil, cliente-escritorio.',
            ]
        );

        $proyecto = $validated['proyecto'];
        $rol = $validated['rol_repositorio'];
        $archivo = $validated['archivo_contrato'] ?? 'api-contratos.md';
        $esBackend = $rol === 'backend-api';

        $directrizRol = $esBackend
            ? <<<MARKDOWN
### Estrategia para `backend-api` (Productor del Contrato)
1. Inspecciona las rutas reales, controladores, Form Requests / validadores, DTOs, Resources de respuesta y códigos de estado HTTP implementados en este repositorio.
2. Lee la versión actual de `{$archivo}` en el proyecto `{$proyecto}` usando la herramienta `leer-documento` (o consulta `listar-proyectos-y-docs` si aún no existe).
3. Detecta endpoints nuevos, parámetros modificados, cabeceras de autenticación, estructuras JSON de respuesta, paginación y errores (`4xx`/`5xx`) que difieran del documento SSOT.
4. Si encuentras cambios intencionales en el código backend, actualiza `{$archivo}` mediante `guardar-documento` (en modo `reemplazar` manteniendo intactas las secciones vigentes) e incluye un `mensaje_commit` claro con el resumen de cambios contractuales.
5. Si detectas una ruptura de compatibilidad hacia atrás (breaking change), documéntala explícitamente en una sección de **Notas de Migración / Breaking Changes** dentro de `{$archivo}` para alertar a Frontend Web, App Móvil y Cliente de Escritorio.
MARKDOWN
            : <<<MARKDOWN
### Estrategia para `{$rol}` (Consumidor del Contrato)
1. Lee la especificación oficial desde el servidor SSOT ejecutando `leer-documento` con `proyecto: "{$proyecto}"` y `archivo: "{$archivo}"` (URI `ssot://{$proyecto}/{$archivo}`).
2. Si también necesitas contexto de entidades o reglas de validación, revisa `modelos-datos.md` y `reglas-negocio.md` del proyecto `{$proyecto}` usando `buscar-en-docs` o `leer-documento`.
3. Analiza en este repositorio local los clientes HTTP, servicios de API, interfaces/tipos (TypeScript/Dart/Kotlin/Swift/C#), serializadores y manejo de errores.
4. Compara cada endpoint consumido contra el contrato oficial en `{$archivo}`:
   - Rutas, verbos HTTP y query/path params.
   - Esquemas de payload (request body) y tipos de datos/nulabilidad en responses.
   - Cabeceras requeridas (`Authorization`, versionado, idempotencia) y códigos de error esperados.
5. Adapta el código cliente de este repositorio para alinearlo estrictamente con `{$archivo}`. **No modifiques** `{$archivo}` desde un repositorio consumidor salvo que el usuario lo autorice expresamente tras consensuar un cambio con Backend.
MARKDOWN;

        $mensajeAsistente = 'Entendido. Actuaré como arquitecto integrador respetando el servidor MCP SSOT como Fuente Única de la Verdad para mantener sincronizados todos los repositorios del ecosistema.';

        $mensajeUsuario = <<<MARKDOWN
Ejecuta una sincronización completa de contratos de API para el proyecto **`{$proyecto}`** desde este repositorio con rol **`{$rol}`**.

- **Documento SSOT objetivo:** `{$archivo}` (`ssot://{$proyecto}/{$archivo}`)
- **Servidor MCP:** Fuente Única de la Verdad (SSOT)

{$directrizRol}

### Formato del Reporte Final
Al concluir, entrégame un resumen conciso con:
1. **Discrepancias detectadas** entre el código local y `ssot://{$proyecto}/{$archivo}`.
2. **Acciones aplicadas** (actualización en el servidor SSOT o refactorización de servicios/tipos locales).
3. **Riesgos o pendientes** que otros equipos del proyecto `{$proyecto}` deban conocer.
MARKDOWN;

        return [
            Response::text($mensajeAsistente)->asAssistant(),
            Response::text($mensajeUsuario),
        ];
    }

    /**
     * Define los argumentos personalizables de la plantilla Prompt.
     *
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'proyecto',
                description: 'Identificador del proyecto en el servidor SSOT (ej. "ecommerce-core").',
                required: true,
            ),
            new Argument(
                name: 'rol_repositorio',
                description: 'Rol del repositorio actual: "backend-api", "frontend-web", "app-movil" o "cliente-escritorio".',
                required: true,
            ),
            new Argument(
                name: 'archivo_contrato',
                description: 'Nombre del archivo de contratos en SSOT (por defecto "api-contratos.md").',
                required: false,
            ),
        ];
    }
}
