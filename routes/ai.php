<?php

use App\Http\Middleware\MeasureMcpUsage;
use App\Mcp\Servers\MizarelServer;
use Laravel\Mcp\Facades\Mcp;

/*
| The MCP server of Mizarel, loaded by laravel/mcp outside the web group.
|
| A personal Sanctum key with the `mcp` ability (made from the «Collega il tuo
| agente» page), sent as `Authorization: Bearer`. Three locks: a valid key, the
| ability, and an active user. What the user can do depends on the role (the
| tools that write are not even listed to a reader).
*/
Mcp::web('/mcp', MizarelServer::class)
    ->middleware(['auth:sanctum', 'abilities:mcp', 'active', 'throttle:240,1', MeasureMcpUsage::class]);
