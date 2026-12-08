<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\User;
use App\Services\SsotStorageService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class DashboardController extends Controller
{
    /**
     * Renderiza el panel principal con métricas SSOT filtradas por acceso del usuario.
     */
    public function __invoke(Request $request, SsotStorageService $storage): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        if ($user->isAdmin()) {
            $storage->syncDiskProjectsToDatabase($user->id);
        }

        $accessibleSlugs = Proyecto::query()
            ->accessibleBy($user)
            ->pluck('slug')
            ->all();

        $ssotTree = $user->isAdmin()
            ? $storage->listProjectsAndDocs()
            : $storage->listProjectsAndDocs(allowedProjects: $accessibleSlugs);

        $totalBytes = 0;
        $recentDocuments = [];

        foreach ($ssotTree['proyectos'] as $proj) {
            foreach ($proj['documentos'] as $doc) {
                $totalBytes += $doc['tamano_bytes'];
                $recentDocuments[] = [
                    'proyecto' => $proj['proyecto'],
                    ...$doc,
                ];
            }
        }

        usort(
            $recentDocuments,
            static fn (array $a, array $b): int => strcmp($b['ultima_modificacion'], $a['ultima_modificacion'])
        );

        $tokens = $user->tokens()
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('Dashboard', [
            'stats' => [
                'total_proyectos' => count($accessibleSlugs),
                'total_archivos' => $ssotTree['total_documentos'],
                'tamano_total_bytes' => $totalBytes,
                'total_usuarios' => $user->isAdmin() ? User::query()->count() : null,
            ],
            'recent_documents' => array_slice($recentDocuments, 0, 8),
            'tokens' => $tokens,
        ]);
    }
}
