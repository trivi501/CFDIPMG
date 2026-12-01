<?php

use App\Http\Controllers\Api\AutofacturaController;
use App\Http\Controllers\Api\ReceiptIngestController;
use Illuminate\Support\Facades\Route;

Route::middleware('api.key')->prefix('v1')->group(function () {
    Route::post('/receipts', [ReceiptIngestController::class, 'store']);
    Route::get('/receipts/{external_id}', [ReceiptIngestController::class, 'show']);

    // Portal público de autofacturación (proyecto aparte). POST para no poner el RFC en la URL.
    Route::middleware('throttle:120,1')->prefix('autofactura')->group(function () {
        Route::post('/consulta', [AutofacturaController::class, 'consulta']);
        Route::post('/facturar', [AutofacturaController::class, 'facturar']);
        Route::post('/descargar', [AutofacturaController::class, 'descargar']);
    });
});
