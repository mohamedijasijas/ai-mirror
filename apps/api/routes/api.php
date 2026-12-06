<?php
use Illuminate\Support\Facades\Route;
Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'service' => 'ai-mirror-api',
        'status' => 'ok',
        'version' => '0.1.0',
    ]))->middleware('throttle:60,1');
});
