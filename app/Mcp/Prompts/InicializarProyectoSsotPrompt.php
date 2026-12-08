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

#[Name('inicializar-proyecto-ssot')]
#[Title('Inicializar Proyecto Multi-App en SSOT')]
#[Description('Genera y persiste la estructura base de documentación Markdown (arquitectura.md, api-contratos.md, modelos-datos.md y reglas-negocio.md) para un proyecto nuevo en el servidor SSOT.')]
class InicializarProyectoSsotPrompt extends Prompt
{
    /**
     * Construye el prompt guiado para inicializar los cuatro documentos fundacionales de un proyecto.
     *
     * @return array<int, Response>
     */
    public function handle(Request $request): array
    {
        $validated = $request->validate(
            [
                'proyecto' => ['required', 'string', 'max:64'],
                'descripcion' => ['nullable', 'string', 'max:500'],
                'aplicaciones' => ['nullable', 'string', 'max:300'],
            ],
            [
                'proyecto.required' => 'Debes indicar el nombre identificador del proyecto nuevo (ej. "logistica-omnicanal").',
            ]
        );

        $proyecto = $validated['proyecto'];
        $descripcion = $validated['descripcion'] ?? 'Ecosistema de software multi-aplicación gestionado bajo arquitectura de Fuente Única de la Verdad (SSOT).';
        $aplicaciones = $validated['aplicaciones'] ?? 'Backend API, Frontend Web, App Móvil y Cliente de Escritorio';

        $mensajeUsuario = <<<MARKDOWN
Inicializa la documentación base de Fuente Única de la Verdad (SSOT) para el nuevo proyecto **`{$proyecto}`**.

### Contexto del Proyecto
- **Identificador del Proyecto:** `{$proyecto}`
- **Descripción General:** {$descripcion}
- **Aplicaciones Integrantes:** {$aplicaciones}

### Instrucciones Paso a Paso
1. Verifica primero mediante `listar-proyectos-y-docs` (filtrando por `proyecto: "{$proyecto}"`) si ya existen documentos previos para no sobrescribir información valiosa accidentalmente.
2. Si el repositorio local actual contiene código fuente del proyecto, analízalo brevemente para enriquecer la documentación inicial con datos reales; si es un proyecto desde cero, redacta una estructura base limpia, rigurosa y lista para evolucionar.
3. Crea los siguientes **4 documentos fundacionales** invocando `guardar-documento` (con `proyecto: "{$proyecto}"`, `modo: "reemplazar"` y un `mensaje_commit` descriptivo):

   - **`arquitectura.md`**:
     - Visión general del ecosistema y topología de aplicaciones ({$aplicaciones}).
     - Stack tecnológico por capa, autenticación transversal, entornos y comunicación entre servicios.
     - Convenciones de versionado, manejo de errores globales y estándares de observabilidad.

   - **`api-contratos.md`**:
     - Convenciones base de la API (URL base, versionado `/v1`, cabeceras `Authorization: Bearer`, formato estándar de respuestas y errores).
     - Catálogo estructurado de endpoints agrupados por dominio (Método, Ruta, Request Schema, Response `2xx` y códigos de error).

   - **`modelos-datos.md`**:
     - Entidades principales del dominio, atributos con tipos exactos, nulabilidad y claves primarias/foráneas.
     - Estados/Enums compartidos entre Backend, Web, Móvil y Escritorio, junto con sus relaciones.

   - **`reglas-negocio.md`**:
     - Invariantes del dominio, flujos críticos, permisos por rol y validaciones transversales.
     - Casos borde, políticas de idempotencia y reglas que todos los clientes deben respetar.

4. Al finalizar, confirma las URIs `ssot://{$proyecto}/{archivo}` creadas y el estado de sincronización en Git devuelto por cada llamada.
MARKDOWN;

        return [
            Response::text('Preparado para diseñar e inicializar los documentos fundacionales del proyecto en el servidor MCP SSOT.')->asAssistant(),
            Response::text($mensajeUsuario),
        ];
    }

    /**
     * Define los argumentos aceptados por el prompt de inicialización.
     *
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'proyecto',
                description: 'Nombre identificador del nuevo proyecto (ej. "fintech-pagos").',
                required: true,
            ),
            new Argument(
                name: 'descripcion',
                description: 'Resumen funcional del proyecto o dominio de negocio.',
                required: false,
            ),
            new Argument(
                name: 'aplicaciones',
                description: 'Listado de aplicaciones y tecnologías que conforman el proyecto (ej. "API Laravel, Web React, Móvil Flutter").',
                required: false,
            ),
        ];
    }
}
