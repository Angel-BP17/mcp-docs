<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Prompts\InicializarProyectoSsotPrompt;
use App\Mcp\Prompts\SincronizarContratoApiPrompt;
use App\Mcp\Resources\DocumentoMarkdownResource;
use App\Mcp\Tools\BuscarEnDocsTool;
use App\Mcp\Tools\EliminarDocumentoTool;
use App\Mcp\Tools\GuardarDocumentoTool;
use App\Mcp\Tools\HistorialDocumentoTool;
use App\Mcp\Tools\LeerDocumentoTool;
use App\Mcp\Tools\ListarConsultasAgentesTool;
use App\Mcp\Tools\ListarProyectosYDocsTool;
use App\Mcp\Tools\PreguntarAAgenteTool;
use App\Mcp\Tools\ResponderConsultaAgenteTool;
use App\Mcp\Tools\RestaurarDocumentoTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Server\Tool;

#[Name('SSOT Docs Server')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
Este servidor MCP gestiona la **Fuente Única de la Verdad (Single Source of Truth - SSOT)** en archivos Markdown (`.md`) para ecosistemas compuestos por múltiples aplicaciones (Backend API, Frontend Web, App Móvil y Cliente de Escritorio).

### Flujo recomendado para agentes de IA:
1. Usa `listar-proyectos-y-docs` para descubrir los proyectos y documentos disponibles antes de crear archivos duplicados.
2. Usa `buscar-en-docs` para localizar endpoints, entidades o reglas específicas por palabra clave o expresión regular sin consumir contexto innecesario.
3. Usa `leer-documento` o el recurso `ssot://{proyecto}/{archivo}` para consultar especificaciones completas (`arquitectura.md`, `api-contratos.md`, `modelos-datos.md`, `reglas-negocio.md`).
4. Usa `guardar-documento` (modo `reemplazar` o `anexar`) para mantener actualizada la documentación técnica; cada escritura queda versionada automáticamente en Git.
5. Usa `eliminar-documento` únicamente cuando un documento haya quedado obsoleto y haya sido reemplazado o retirado formalmente.
6. Usa `listar-consultas-agentes`, `preguntar-a-agente` y `responder-consulta-agente` para resolver dudas técnicas directamente con los agentes de otras aplicaciones del proyecto.
MARKDOWN)]
class SsotDocsServer extends Server
{
    /**
     * Herramientas registradas en el servidor MCP SSOT.
     *
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListarProyectosYDocsTool::class,
        LeerDocumentoTool::class,
        BuscarEnDocsTool::class,
        GuardarDocumentoTool::class,
        EliminarDocumentoTool::class,
        HistorialDocumentoTool::class,
        RestaurarDocumentoTool::class,
        PreguntarAAgenteTool::class,
        ListarConsultasAgentesTool::class,
        ResponderConsultaAgenteTool::class,
    ];

    /**
     * Recursos y plantillas URI registrados en el servidor MCP SSOT.
     *
     * @var array<int, class-string<resource>>
     */
    protected array $resources = [
        DocumentoMarkdownResource::class,
    ];

    /**
     * Plantillas de Prompts reutilizables para clientes de IA.
     *
     * @var array<int, class-string<Prompt>>
     */
    protected array $prompts = [
        SincronizarContratoApiPrompt::class,
        InicializarProyectoSsotPrompt::class,
    ];
}
