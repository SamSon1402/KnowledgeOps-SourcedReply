<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AskController;
use App\Http\Controllers\Api\SourceController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\TelemetryController;
use App\Http\Controllers\Channels\SlackWebhookController;
use App\Http\Controllers\Channels\TeamsWebhookController;
use App\Http\Controllers\Channels\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| Two distinct surfaces:
|
|   /v1/...           Internal tenant API (Sanctum-guarded).
|   /channels/.../*   Public channel webhooks. NOT Sanctum-guarded —
|                     authenticity is verified by per-platform HMAC.
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function (): void {

    // Direct ask — same RAG pipeline the webhooks use, exposed for
    // dashboards, tests, and Postman.
    Route::post  ('/ask',                  [AskController::class, 'ask'])->name('ask');

    // Sources (Drive folders, Notion workspaces, Confluence spaces)
    Route::get   ('/sources',              [SourceController::class, 'index'])->name('sources.index');
    Route::post  ('/sources',              [SourceController::class, 'store'])->name('sources.store');
    Route::post  ('/sources/{source}/reindex', [SourceController::class, 'reindex'])->name('sources.reindex');

    // Documents — read-only KB browser
    Route::get   ('/documents',            [DocumentController::class, 'index'])->name('documents.index');
    Route::get   ('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');

    // Telemetry
    Route::get   ('/telemetry/coverage',   [TelemetryController::class, 'coverage'])->name('telemetry.coverage');
    Route::get   ('/telemetry/staleness',  [TelemetryController::class, 'staleness'])->name('telemetry.staleness');
});

/*
|--------------------------------------------------------------------------
| Channel webhooks
|--------------------------------------------------------------------------
| Each channel verifies its own HMAC inside the controller. The controllers
| are thin — they hand the raw payload to the adapter, which normalises it
| into an IncomingMessage and dispatches AnswerQuestionJob.
*/

Route::prefix('channels')->group(function (): void {
    Route::post('/slack/events',     [SlackWebhookController::class, 'handle'])->name('channels.slack');
    Route::post('/teams/messages',   [TeamsWebhookController::class, 'handle'])->name('channels.teams');
    Route::match(['get', 'post'], '/whatsapp/webhook', [WhatsAppWebhookController::class, 'handle'])->name('channels.whatsapp');
});

Route::get('/health', fn () => ['status' => 'ok', 'time' => now()->toIso8601String()]);
