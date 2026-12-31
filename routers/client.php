<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\EnsureStatefulRequests;
use Pterodactyl\BlueprintFramework\Extensions\fpmcp\Controllers\McpController;

// Without this middleware the route ignores session cookies, so only API keys can sign in.
Route::post('/', [McpController::class, 'handle'])->withoutMiddleware(EnsureStatefulRequests::class);
