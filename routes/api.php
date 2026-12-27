<?php

use App\Http\Controllers\McpController;
use App\Http\Middleware\McpAuth;
use Illuminate\Support\Facades\Route;

// Remote MCP server for Claude: posts and sliders of almanyadayiz.de
Route::post('mcp', McpController::class)->middleware(['throttle:120,1', McpAuth::class]);
