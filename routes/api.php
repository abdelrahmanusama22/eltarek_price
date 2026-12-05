<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CatalogExportController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/export-catalog', [CatalogExportController::class, 'export'])
    ->middleware([\App\Http\Middleware\VerifyCatalogExportAccess::class, 'throttle:60,1']);
