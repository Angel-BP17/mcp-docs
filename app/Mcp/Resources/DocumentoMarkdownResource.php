<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Exceptions\SsotDocumentNotFoundException;
use App\Exceptions\SsotPathException;
use App\Models\User;
use App\Services\SsotAccessService;
use App\Services\SsotStorageService;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Support\UriTemplate;

#[Name('documento-markdown-ssot')]
#[Title('Documento Markdown SSOT')]
#[Description('Accede directamente al contenido completo de un archivo Markdown de la Fuente de la Verdad mediante su URI ssot://{proyecto}/{archivo}.')]
#[MimeType('text/markdown')]
class DocumentoMarkdownResource extends Resource implements HasUriTemplate
{
    /**
     * Define la plantilla URI dinámica para leer documentos por proyecto y archivo.
     */
    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('ssot://{proyecto}/{archivo}');
    }

    /**
     * Resuelve y devuelve el contenido Markdown del documento solicitado si el usuario tiene acceso.
     */
    public function handle(Request $request, SsotStorageService $storage, SsotAccessService $access): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return Response::error('Autenticación requerida para leer documentos SSOT.');
        }

        $proyecto = (string) $request->get('proyecto', '');
        $archivo = (string) $request->get('archivo', '');

        try {
            $safeProject = $storage->normalizeProjectIdentifier($proyecto);

            if (! $access->canAccessProject($user, $safeProject)) {
                return Response::error("No existe el proyecto '{$safeProject}' o no tienes permiso para acceder a él.");
            }

            $documento = $storage->readDocument($safeProject, $archivo);

            return Response::text($documento['contenido']);
        } catch (SsotPathException|SsotDocumentNotFoundException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
