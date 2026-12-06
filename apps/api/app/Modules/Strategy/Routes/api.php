<?php

declare(strict_types=1);

use App\Modules\Strategy\Http\Controllers\AngleController;
use App\Modules\Strategy\Http\Controllers\ClientCommentController;
use App\Modules\Strategy\Http\Controllers\CompletionController;
use App\Modules\Strategy\Http\Controllers\ConceptController;
use App\Modules\Strategy\Http\Controllers\ConceptImageController;
use App\Modules\Strategy\Http\Controllers\ConceptLinkController;
use App\Modules\Strategy\Http\Controllers\FootageReviewController;
use App\Modules\Strategy\Http\Controllers\HandoffController;
use App\Modules\Strategy\Http\Controllers\MatrixController;
use App\Modules\Strategy\Http\Controllers\PersonaController;
use App\Modules\Strategy\Http\Controllers\ScriptController;
use App\Modules\Strategy\Http\Controllers\ScriptImageController;
use App\Modules\Strategy\Http\Controllers\ScriptLanguageController;
use App\Modules\Strategy\Http\Controllers\ScriptLineController;
use App\Modules\Strategy\Http\Controllers\ScriptReviewController;
use App\Modules\Strategy\Http\Controllers\SectionAnswerController;
use App\Modules\Strategy\Http\Controllers\StrategyController;
use App\Modules\Strategy\Http\Controllers\UspController;
use App\Modules\Strategy\Http\Controllers\WaveCopyController;
use App\Modules\Strategy\Http\Controllers\WaveCreatorController;
use App\Modules\Strategy\Notes\NoteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Strategy module routes (PL-2.1, PL-2.2)
|--------------------------------------------------------------------------
|
| Standard tenant stack (auth:web + tenancy.agency + tenancy), nested under the wave. Every action starts with the
| flag check (BOTH `waves_enabled` and `strategy_enabled`: 404 `not_found`), then the brand and wave checks (404).
| `{usp}` is a plain ulid looked up THROUGH the wave in the service, so a card of another wave or agency is a 404.
| See docs/security/tenancy.md §3.
|
*/

Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}/brands/{brand}/waves/{wave}/strategy')
    ->group(function (): void {
        Route::get('/', [StrategyController::class, 'show'])->withTrashed()->name('waves.strategy.show');
        Route::patch('audience-title', [StrategyController::class, 'audienceTitle'])->withTrashed()->name('waves.strategy.audience-title');

        // PL-2.5 — "Mark as complete" and "Reopen" (USPs, Personas, Matrix; Concepts is automatic) and internal notes.
        Route::put('completions/{step}', [CompletionController::class, 'mark'])->whereIn('step', ['usps', 'personas', 'matrix'])->withTrashed()->name('waves.strategy.completions.mark');
        Route::delete('completions/{step}', [CompletionController::class, 'reopen'])->whereIn('step', ['usps', 'personas', 'matrix'])->withTrashed()->name('waves.strategy.completions.reopen');
        Route::get('notes', [NoteController::class, 'index'])->withTrashed()->name('waves.strategy.notes.index');
        Route::post('notes', [NoteController::class, 'store'])->withTrashed()->name('waves.strategy.notes.store');
        Route::post('notes/{note}/replies', [NoteController::class, 'reply'])->withTrashed()->name('waves.strategy.notes.reply');
        Route::patch('notes/{note}', [NoteController::class, 'update'])->withTrashed()->name('waves.strategy.notes.update');
        Route::delete('notes/{note}', [NoteController::class, 'destroy'])->withTrashed()->name('waves.strategy.notes.destroy');

        // PL-5.1 R2 — record a section answer on the client's behalf (admin, manager).
        Route::get('sections-client-answers', [SectionAnswerController::class, 'index'])->withTrashed()->name('waves.strategy.sections.client-answers');
        Route::post('sections/{section}/client-answer', [SectionAnswerController::class, 'record'])->whereIn('section', ['usps', 'personas', 'matrix'])->withTrashed()->name('waves.strategy.sections.client-answer');

        // PL-5.1 S8 — the comment threads with the brand's people (NOT the internal notes). Writes are rate limited per user.
        Route::get('client-comments', [ClientCommentController::class, 'index'])->withTrashed()->name('waves.strategy.client-comments.index');
        Route::middleware('throttle:agency-comments')->group(function (): void {
            Route::post('client-comments', [ClientCommentController::class, 'store'])->withTrashed()->name('waves.strategy.client-comments.store');
            Route::post('client-comments/{comment}/replies', [ClientCommentController::class, 'reply'])->withTrashed()->name('waves.strategy.client-comments.reply');
            Route::patch('client-comments/{comment}', [ClientCommentController::class, 'update'])->withTrashed()->name('waves.strategy.client-comments.update');
            Route::delete('client-comments/{comment}', [ClientCommentController::class, 'destroy'])->withTrashed()->name('waves.strategy.client-comments.destroy');
            Route::put('client-comments/{comment}/resolution', [ClientCommentController::class, 'resolve'])->withTrashed()->name('waves.strategy.client-comments.resolve');
            Route::delete('client-comments/{comment}/resolution', [ClientCommentController::class, 'reopen'])->withTrashed()->name('waves.strategy.client-comments.reopen');
            Route::post('client-comments/{comment}/remove-text', [ClientCommentController::class, 'removeText'])->withTrashed()->name('waves.strategy.client-comments.remove-text');
        });

        // PL-3.3 — copy from a previous wave: what a copy of this wave would bring, and the image copy of this (new) wave.
        Route::get('copy-preview', [WaveCopyController::class, 'preview'])->withTrashed()->name('waves.strategy.copy.preview');
        Route::get('copy', [WaveCopyController::class, 'show'])->withTrashed()->name('waves.strategy.copy.show');
        Route::post('copy/retry', [WaveCopyController::class, 'retry'])->withTrashed()->name('waves.strategy.copy.retry');

        // PL-3.1 — the creators of the wave (step 5). Literal `candidates` BEFORE `{slot}`. ALL THREE flags (404).
        Route::get('creators', [WaveCreatorController::class, 'index'])->withTrashed()->name('waves.strategy.creators.index');
        Route::get('creators/candidates', [WaveCreatorController::class, 'candidates'])->withTrashed()->name('waves.strategy.creators.candidates');
        Route::post('creators', [WaveCreatorController::class, 'store'])->withTrashed()->name('waves.strategy.creators.store');
        Route::patch('creators/{slot}', [WaveCreatorController::class, 'update'])->withTrashed()->name('waves.strategy.creators.update');
        // PL-6.1 — "not selected" (admin, manager). Literal `not-selected` BEFORE `{slot}`. Needs the hand-off flag too (404).
        Route::get('creators/not-selected/remaining', [WaveCreatorController::class, 'notSelectedRemaining'])->withTrashed()->name('waves.strategy.creators.not-selected.remaining');
        Route::post('creators/not-selected', [WaveCreatorController::class, 'notSelectedMany'])->withTrashed()->name('waves.strategy.creators.not-selected.many');
        Route::post('creators/{slot}/not-selected', [WaveCreatorController::class, 'notSelected'])->withTrashed()->name('waves.strategy.creators.not-selected');
        Route::post('creators/{slot}/replace', [WaveCreatorController::class, 'replace'])->withTrashed()->name('waves.strategy.creators.replace');
        // PL-6.2 — sending the brief. The hand-off flag and the four before it (404). Literal `handoff` BEFORE nothing: no `{slot}` clash.
        Route::get('handoff', [HandoffController::class, 'settings'])->withTrashed()->name('waves.strategy.handoff.settings');
        Route::patch('handoff', [HandoffController::class, 'updateSettings'])->withTrashed()->name('waves.strategy.handoff.settings.update');
        Route::get('creators/{slot}/brief/preview', [HandoffController::class, 'preview'])->withTrashed()->name('waves.strategy.creators.brief.preview');
        Route::post('creators/{slot}/brief', [HandoffController::class, 'send'])->withTrashed()->name('waves.strategy.creators.brief.send');
        Route::post('creators/{slot}/brief/resend', [HandoffController::class, 'resend'])->withTrashed()->name('waves.strategy.creators.brief.resend');
        Route::post('creators/{slot}/brief/update', [HandoffController::class, 'update'])->withTrashed()->name('waves.strategy.creators.brief.update');
        Route::patch('creators/{slot}/brief/dates', [HandoffController::class, 'changeDates'])->withTrashed()->name('waves.strategy.creators.brief.dates');
        // PL-6.3 — the creator's footage, agency side. Reads and reviews: admin, manager, staff. A link is made only by the POSTs.
        Route::get('creators/{slot}/footage', [FootageReviewController::class, 'show'])->withTrashed()->name('waves.strategy.creators.footage.show');
        Route::post('creators/{slot}/footage/clips/{clip}/play', [FootageReviewController::class, 'play'])->middleware('throttle:footage-link')->withTrashed()->name('waves.strategy.creators.footage.play');
        Route::post('creators/{slot}/footage/clips/{clip}/download', [FootageReviewController::class, 'download'])->middleware('throttle:footage-link')->withTrashed()->name('waves.strategy.creators.footage.download');
        Route::post('creators/{slot}/footage/extras/{extra}/play', [FootageReviewController::class, 'playExtra'])->middleware('throttle:footage-link')->withTrashed()->name('waves.strategy.creators.footage.extras.play');
        Route::post('creators/{slot}/footage/extras/{extra}/download', [FootageReviewController::class, 'downloadExtra'])->middleware('throttle:footage-link')->withTrashed()->name('waves.strategy.creators.footage.extras.download');
        Route::post('creators/{slot}/footage/clips/{clip}/approve', [FootageReviewController::class, 'approve'])->middleware('throttle:footage-write')->withTrashed()->name('waves.strategy.creators.footage.approve');
        Route::post('creators/{slot}/footage/clips/{clip}/refilm', [FootageReviewController::class, 'refilm'])->middleware('throttle:footage-write')->withTrashed()->name('waves.strategy.creators.footage.refilm');
        Route::delete('creators/{slot}', [WaveCreatorController::class, 'destroy'])->withTrashed()->name('waves.strategy.creators.destroy');
        Route::get('creators/{slot}/decisions', [WaveCreatorController::class, 'decisionHistory'])->withTrashed()->name('waves.strategy.creators.decisions');
        Route::post('creators/{slot}/decisions', [WaveCreatorController::class, 'decide'])->withTrashed()->name('waves.strategy.creators.decide');

        // PL-3.2a — the scripts of the wave (step 6). Literal `archived` BEFORE `{script}`. ALL THREE flags (404).
        Route::get('scripts', [ScriptController::class, 'index'])->withTrashed()->name('waves.strategy.scripts.index');
        Route::get('scripts/archived', [ScriptController::class, 'archived'])->withTrashed()->name('waves.strategy.scripts.archived');
        Route::post('scripts/archived/{script}/restore', [ScriptController::class, 'restore'])->withTrashed()->name('waves.strategy.scripts.archived.restore');
        Route::delete('scripts/archived/{script}', [ScriptController::class, 'destroyArchived'])->withTrashed()->name('waves.strategy.scripts.archived.destroy');
        Route::post('scripts', [ScriptController::class, 'store'])->withTrashed()->name('waves.strategy.scripts.store');
        Route::get('scripts/{script}', [ScriptController::class, 'show'])->withTrashed()->name('waves.strategy.scripts.show');
        Route::post('scripts/{script}/status', [ScriptReviewController::class, 'status'])->withTrashed()->name('waves.strategy.scripts.status');
        Route::get('scripts/{script}/versions', [ScriptReviewController::class, 'versions'])->withTrashed()->name('waves.strategy.scripts.versions.index');
        Route::post('scripts/{script}/versions', [ScriptReviewController::class, 'send'])->withTrashed()->name('waves.strategy.scripts.versions.send');
        Route::get('scripts/{script}/versions/{number}', [ScriptReviewController::class, 'version'])->whereNumber('number')->withTrashed()->name('waves.strategy.scripts.versions.show');
        Route::post('scripts/{script}/versions/{number}/decision', [ScriptReviewController::class, 'decide'])->whereNumber('number')->withTrashed()->name('waves.strategy.scripts.versions.decision');
        Route::get('scripts/{script}/versions/{number}/images/{image}/file', [ScriptReviewController::class, 'versionImageFile'])->whereNumber('number')->withTrashed()->name('waves.strategy.scripts.versions.images.file');
        Route::get('scripts/{script}/versions/{number}/images/{image}/thumbnail', [ScriptReviewController::class, 'versionImageThumbnail'])->whereNumber('number')->withTrashed()->name('waves.strategy.scripts.versions.images.thumbnail');
        Route::put('scripts/{script}/brief', [ScriptController::class, 'brief'])->withTrashed()->name('waves.strategy.scripts.brief');
        Route::post('scripts/{script}/archive', [ScriptController::class, 'archive'])->withTrashed()->name('waves.strategy.scripts.archive');
        Route::post('scripts/{script}/hooks', [ScriptController::class, 'hookStore'])->withTrashed()->name('waves.strategy.scripts.hooks.store');
        // PL-3.2b — hooks order, lines, B-roll, images and the market script languages. Literal `order` BEFORE `{hook}` / `{line}`.
        Route::get('markets/{market}/script-languages', [ScriptLanguageController::class, 'show'])->withTrashed()->name('waves.strategy.markets.script-languages.show');
        Route::put('markets/{market}/script-languages', [ScriptLanguageController::class, 'update'])->withTrashed()->name('waves.strategy.markets.script-languages.update');
        Route::put('scripts/{script}/hooks/order', [ScriptLineController::class, 'hookOrder'])->withTrashed()->name('waves.strategy.scripts.hooks.order');
        Route::post('scripts/{script}/lines', [ScriptLineController::class, 'store'])->withTrashed()->name('waves.strategy.scripts.lines.store');
        Route::put('scripts/{script}/lines/order', [ScriptLineController::class, 'order'])->withTrashed()->name('waves.strategy.scripts.lines.order');
        Route::put('scripts/{script}/lines/{line}', [ScriptLineController::class, 'update'])->withTrashed()->name('waves.strategy.scripts.lines.update');
        Route::post('scripts/{script}/lines/{line}/duplicate', [ScriptLineController::class, 'duplicate'])->withTrashed()->name('waves.strategy.scripts.lines.duplicate');
        Route::delete('scripts/{script}/lines/{line}', [ScriptLineController::class, 'destroy'])->withTrashed()->name('waves.strategy.scripts.lines.destroy');
        Route::post('scripts/{script}/lines/{line}/broll', [ScriptLineController::class, 'brollStore'])->withTrashed()->name('waves.strategy.scripts.lines.broll.store');
        Route::put('scripts/{script}/lines/{line}/broll/order', [ScriptLineController::class, 'brollOrder'])->withTrashed()->name('waves.strategy.scripts.lines.broll.order');
        Route::delete('scripts/{script}/lines/{line}/broll/{broll}', [ScriptLineController::class, 'brollDestroy'])->withTrashed()->name('waves.strategy.scripts.lines.broll.destroy');
        Route::post('scripts/{script}/images/uploads/init', [ScriptImageController::class, 'init'])->withTrashed()->name('waves.strategy.scripts.images.init');
        Route::post('scripts/{script}/images/uploads/complete', [ScriptImageController::class, 'complete'])->withTrashed()->name('waves.strategy.scripts.images.complete');
        Route::put('scripts/{script}/images/order', [ScriptImageController::class, 'order'])->withTrashed()->name('waves.strategy.scripts.images.order');
        Route::get('scripts/{script}/images/{image}/file', [ScriptImageController::class, 'file'])->withTrashed()->name('waves.strategy.scripts.images.file');
        Route::get('scripts/{script}/images/{image}/thumbnail', [ScriptImageController::class, 'thumbnail'])->withTrashed()->name('waves.strategy.scripts.images.thumbnail');
        Route::delete('scripts/{script}/images/{image}', [ScriptImageController::class, 'destroy'])->withTrashed()->name('waves.strategy.scripts.images.destroy');
        Route::put('scripts/{script}/hooks/{hook}', [ScriptController::class, 'hookUpdate'])->withTrashed()->name('waves.strategy.scripts.hooks.update');
        Route::post('scripts/{script}/hooks/{hook}/duplicate', [ScriptController::class, 'hookDuplicate'])->withTrashed()->name('waves.strategy.scripts.hooks.duplicate');
        Route::delete('scripts/{script}/hooks/{hook}', [ScriptController::class, 'hookDestroy'])->withTrashed()->name('waves.strategy.scripts.hooks.destroy');

        Route::get('usps', [UspController::class, 'index'])->withTrashed()->name('waves.strategy.usps.index');
        Route::post('usps', [UspController::class, 'store'])->withTrashed()->name('waves.strategy.usps.store');
        // Literal route BEFORE `{usp}`.
        Route::put('usps/order', [UspController::class, 'reorder'])->withTrashed()->name('waves.strategy.usps.order');
        Route::patch('usps/{usp}', [UspController::class, 'update'])->withTrashed()->name('waves.strategy.usps.update');
        Route::delete('usps/{usp}', [UspController::class, 'destroy'])->withTrashed()->name('waves.strategy.usps.destroy');

        Route::get('personas', [PersonaController::class, 'index'])->withTrashed()->name('waves.strategy.personas.index');
        Route::post('personas', [PersonaController::class, 'store'])->withTrashed()->name('waves.strategy.personas.store');
        // Literal route BEFORE `{persona}`.
        Route::post('personas/copy', [PersonaController::class, 'copy'])->withTrashed()->name('waves.strategy.personas.copy');
        Route::patch('personas/{persona}', [PersonaController::class, 'update'])->withTrashed()->name('waves.strategy.personas.update');
        Route::delete('personas/{persona}', [PersonaController::class, 'destroy'])->withTrashed()->name('waves.strategy.personas.destroy');

        Route::post('personas/{persona}/angles', [AngleController::class, 'store'])->withTrashed()->name('waves.strategy.angles.store');
        Route::patch('personas/{persona}/angles/{angle}', [AngleController::class, 'update'])->withTrashed()->name('waves.strategy.angles.update');
        Route::post('personas/{persona}/angles/{angle}/use-matrix-line', [AngleController::class, 'useMatrixLine'])->withTrashed()->name('waves.strategy.angles.use-matrix-line');
        Route::delete('personas/{persona}/angles/{angle}', [AngleController::class, 'destroy'])->withTrashed()->name('waves.strategy.angles.destroy');

        // PL-2.2: the messaging matrix. One market per GET; the PUT takes 1 to 48 cell changes in one transaction.
        Route::get('matrix', [MatrixController::class, 'show'])->withTrashed()->name('waves.strategy.matrix.show');
        Route::put('matrix/cells', [MatrixController::class, 'save'])->withTrashed()->name('waves.strategy.matrix.save');

        // PL-2.3: concepts. `{concept}`, `{image}` and `{link}` are plain ulids looked up THROUGH the wave in the services.
        Route::get('concepts', [ConceptController::class, 'index'])->withTrashed()->name('waves.strategy.concepts.index');
        Route::post('concepts', [ConceptController::class, 'store'])->withTrashed()->name('waves.strategy.concepts.store');
        Route::patch('concepts/{concept}', [ConceptController::class, 'update'])->withTrashed()->name('waves.strategy.concepts.update');
        Route::delete('concepts/{concept}', [ConceptController::class, 'destroy'])->withTrashed()->name('waves.strategy.concepts.destroy');
        Route::post('concepts/{concept}/send', [ConceptController::class, 'send'])->withTrashed()->name('waves.strategy.concepts.send');
        Route::post('concepts/{concept}/duplicate', [ConceptController::class, 'duplicate'])->withTrashed()->name('waves.strategy.concepts.duplicate');
        Route::post('concepts/{concept}/decision', [ConceptController::class, 'decide'])->withTrashed()->name('waves.strategy.concepts.decide');
        Route::get('concepts/{concept}/decisions', [ConceptController::class, 'decisionHistory'])->withTrashed()->name('waves.strategy.concepts.decisions');

        Route::post('concepts/{concept}/images/uploads/init', [ConceptImageController::class, 'init'])->withTrashed()->name('waves.strategy.concepts.images.init');
        Route::post('concepts/{concept}/images/uploads/complete', [ConceptImageController::class, 'complete'])->withTrashed()->name('waves.strategy.concepts.images.complete');
        Route::get('concepts/{concept}/images/{image}/file', [ConceptImageController::class, 'file'])->withTrashed()->name('waves.strategy.concepts.images.file');
        Route::get('concepts/{concept}/images/{image}/thumbnail', [ConceptImageController::class, 'thumbnail'])->withTrashed()->name('waves.strategy.concepts.images.thumbnail');
        Route::delete('concepts/{concept}/images/{image}', [ConceptImageController::class, 'destroy'])->withTrashed()->name('waves.strategy.concepts.images.destroy');

        Route::post('concepts/{concept}/links', [ConceptLinkController::class, 'store'])->withTrashed()->name('waves.strategy.concepts.links.store');
        Route::patch('concepts/{concept}/links/{link}', [ConceptLinkController::class, 'update'])->withTrashed()->name('waves.strategy.concepts.links.update');
        Route::delete('concepts/{concept}/links/{link}', [ConceptLinkController::class, 'destroy'])->withTrashed()->name('waves.strategy.concepts.links.destroy');
    });
