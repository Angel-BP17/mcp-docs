<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeHttpsProxyHeaders
{
    /**
     * Normaliza el esquema HTTPS cuando la petición pasa por múltiples proxies
     * (ej. Cloudflare -> Traefik -> Nginx) donde X-Forwarded-Proto llega como "http".
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldForceHttpsOnRequest($request)) {
            $request->headers->set('X-Forwarded-Proto', 'https');
            $request->headers->set('X-Forwarded-Port', '443');
            $request->server->set('HTTPS', 'on');
            $request->server->set('SERVER_PORT', 443);
        }

        return $next($request);
    }

    private function shouldForceHttpsOnRequest(Request $request): bool
    {
        $cfVisitor = (string) $request->headers->get('CF-Visitor', '');

        if ($cfVisitor !== '' && str_contains(strtolower($cfVisitor), '"https"')) {
            return true;
        }

        if (in_array($request->getHost(), ['127.0.0.1', 'localhost'], true)) {
            return false;
        }

        return app()->isProduction() || str_starts_with((string) config('app.url'), 'https://');
    }
}
