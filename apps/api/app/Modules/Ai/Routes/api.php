<?php

declare(strict_types=1);

use App\Modules\Ai\Http\Controllers\AdminAiLimitController;
use App\Modules\Ai\Http\Controllers\AiDraftController;
use App\Modules\Ai\Http\Controllers\AiUsageController;
use App\Modules\Identity\Http\Middleware\EnsureMfaForAdmins;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI drafts (PL-9.1 and PL-9.2)
|--------------------------------------------------------------------------
|
| Every action starts with the flag (`ai_enabled` and the two it needs: 404 `not_found`). The agency routes are the standard tenant stack,
| nested under the wave; `{run}` and `{draft}` are plain ulids looked up THROUGH the wave, so another wave's or agency's is a 404. An archived
| brand's routes are a 404 (no `withTrashed`). Nothing here is on the editor's list, so an editor is refused before the controller.
|
*/

Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}/brands/{brand}/waves/{wave}/ai')
    ->name('ai.')
    ->group(function (): void {
        Route::get('/', [AiDraftController::class, 'status'])->name('status');
        Route::get('usps', [AiDraftController::class, 'usps'])->name('usps.show');
        Route::post('usps', [AiDraftController::class, 'askUsps'])->middleware('throttle:ai-ask')->name('usps.ask');
        Route::get('matrix/{market}', [AiDraftController::class, 'matrix'])->name('matrix.show');
        Route::post('matrix/{market}', [AiDraftController::class, 'askMatrix'])->middleware('throttle:ai-ask')->name('matrix.ask');
        Route::get('concepts/{market}', [AiDraftController::class, 'concepts'])->name('concepts.show');
        Route::post('concepts/{market}', [AiDraftController::class, 'askConcepts'])->middleware('throttle:ai-ask')->name('concepts.ask');
        // Scripts and their languages need `creators_scripts_enabled` too (404).
        Route::get('creators/{creator}/script', [AiDraftController::class, 'newScript'])->name('new-script.show');
        Route::post('creators/{creator}/script', [AiDraftController::class, 'askNewScript'])->middleware('throttle:ai-ask')->name('new-script.ask');
        Route::get('scripts/{script}', [AiDraftController::class, 'script'])->name('scripts.show');
        Route::post('scripts/{script}', [AiDraftController::class, 'askScript'])->middleware('throttle:ai-ask')->name('scripts.ask');
        Route::get('scripts/{script}/languages/{language}', [AiDraftController::class, 'translation'])->name('translation.show');
        Route::post('scripts/{script}/languages/{language}', [AiDraftController::class, 'askTranslation'])->middleware('throttle:ai-ask')->name('translation.ask');
        Route::get('runs/{run}', [AiDraftController::class, 'run'])->name('runs.show');
        Route::middleware('throttle:ai-write')->group(function (): void {
            Route::post('drafts/accept', [AiDraftController::class, 'accept'])->name('drafts.accept');
            Route::post('drafts/throw-away', [AiDraftController::class, 'throwAway'])->name('drafts.throw-away');
            Route::patch('drafts/{draft}', [AiDraftController::class, 'edit'])->name('drafts.edit');
        });
    });

// Staging walk C3: this month's amount, for the agency's admin (Settings).
Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])->get('agencies/{agency}/ai/usage', [AiUsageController::class, 'show'])->name('ai.usage');

Route::middleware(['auth:web_admin', EnsureMfaForAdmins::class, 'throttle:ai-write'])
    ->prefix('admin/ai-limits')
    ->name('admin.ai-limits.')
    ->group(function (): void {
        Route::get('/', [AdminAiLimitController::class, 'index'])->name('index');
        Route::put('/', [AdminAiLimitController::class, 'set'])->name('set');
        Route::delete('agencies/{agency}', [AdminAiLimitController::class, 'removeOwn'])->name('remove-own');
    });
