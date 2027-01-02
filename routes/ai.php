<?php

use App\Http\Middleware\McpTokenAuth;
use App\Mcp\Servers\NeuplaceServer;
use Laravel\Mcp\Facades\Mcp;

if (config('neuplace.mcp', true)) {
    Mcp::web('/mcp', NeuplaceServer::class)
        ->middleware([McpTokenAuth::class]);
}
