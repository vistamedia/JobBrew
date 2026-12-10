<?php

use App\Http\Controllers\Api\IngestAlertController;
use App\Http\Controllers\Api\IngestOffersController;
use App\Http\Controllers\Api\RobotController;
use App\Http\Controllers\Api\RunsController;
use Illuminate\Support\Facades\Route;

/*
 * API called by n8n, on the internal Docker network (http://web/api/...).
 * Every request carries the Bearer token N8N_API_TOKEN; every call can be
 * replayed without creating duplicates (decision 0041).
 */

Route::middleware('n8n')->group(function (): void {
    // A run: start, France Travail robot, Gmail alerts, report (decisions 0045 to 0047).
    Route::get('/schedule/should-run', [RunsController::class, 'shouldRun'])->name('api.schedule.should-run');
    Route::get('/search-queries', [RobotController::class, 'searchQueries'])->name('api.search-queries');
    Route::post('/france-travail/responses', [RobotController::class, 'response'])->name('api.france-travail.responses');
    Route::post('/alerts/ingest', IngestAlertController::class)->name('api.alerts.ingest');
    Route::post('/runs/{run}/finish', [RunsController::class, 'finish'])->name('api.runs.finish');
    Route::post('/runs/abort', [RunsController::class, 'abort'])->name('api.runs.abort');

    // Responses of the API "Offres d'emploi", unused while France Travail does not offer it (decisions 0037 and 0045).
    Route::post('/offers/ingest', IngestOffersController::class)->name('api.offers.ingest');
});
