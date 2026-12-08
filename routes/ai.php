<?php

declare(strict_types=1);

use App\Mcp\Servers\SsotDocsServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/ssot', SsotDocsServer::class)
    ->middleware('auth:sanctum');
