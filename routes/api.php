<?php

use App\Http\Controllers\Api\IngestAlertController;
use App\Http\Controllers\Api\IngestOffersController;
use Illuminate\Support\Facades\Route;

/*
 * API called by n8n, on the internal Docker network (http://web/api/...).
 * Every request carries the Bearer token N8N_API_TOKEN; every call can be
 * replayed without creating duplicates (decision 0041).
 *
 * Step 4 adds GET /api/schedule/should-run, GET /api/search-queries and
 * POST /api/runs/{run}/finish.
 */

Route::middleware('n8n')->group(function (): void {
    Route::post('/offers/ingest', IngestOffersController::class)->name('api.offers.ingest');
    Route::post('/alerts/ingest', IngestAlertController::class)->name('api.alerts.ingest');
});
