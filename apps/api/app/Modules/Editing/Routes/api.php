<?php

declare(strict_types=1);

use App\Modules\Editing\Http\Controllers\ClientAdBatchController;
use App\Modules\Editing\Http\Controllers\EditingAdsController;
use App\Modules\Editing\Http\Controllers\EditingController;
use App\Modules\Editing\Http\Controllers\EditingReviewController;
use App\Modules\Editing\Http\Controllers\WaveProgressController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Editing module routes (PL-7.1, pl-7-plan.md §2)
|--------------------------------------------------------------------------
|
| Standard tenant stack (auth:web + tenancy.agency + tenancy). Every route NAME of the first group (PL-7) is on the editor wall's allow-list
| (App\Core\Tenancy\EditorWall::ALLOWED, one by one), so an editor reaches these and nothing else of the agency. Every action starts
| with the flag check (`editing_enabled` and everything it needs: 404 `not_found`, nothing read or written), then the role and the
| job, file or wave, looked up by ulid INSIDE the agency (anything else is the same 404). Parameters are plain ulids (no model binding).
|
*/

Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}/editing')
    ->group(function (): void {
        Route::get('jobs', [EditingController::class, 'index'])->name('editing.jobs.index');
        Route::get('jobs/counts', [EditingController::class, 'counts'])->name('editing.jobs.counts');
        Route::get('jobs/{job}', [EditingController::class, 'show'])->name('editing.jobs.show');
        Route::post('jobs/{job}/claim', [EditingController::class, 'claim'])->middleware('throttle:editing-write')->name('editing.jobs.claim');
        Route::post('jobs/{job}/assign', [EditingController::class, 'assign'])->middleware('throttle:editing-write')->name('editing.jobs.assign');
        Route::post('jobs/{job}/unassign', [EditingController::class, 'unassign'])->middleware('throttle:editing-write')->name('editing.jobs.unassign');
        Route::put('jobs/{job}/notes', [EditingController::class, 'notes'])->middleware('throttle:editing-write')->name('editing.jobs.notes');
        Route::put('jobs/{job}/due', [EditingController::class, 'due'])->middleware('throttle:editing-write')->name('editing.jobs.due');
        Route::post('jobs/{job}/footage/links', [EditingController::class, 'footageLinks'])->middleware('throttle:footage-link')->name('editing.jobs.footage-links');
        Route::get('jobs/{job}/messages', [EditingController::class, 'messages'])->name('editing.jobs.messages.index');
        Route::post('jobs/{job}/messages', [EditingController::class, 'postMessage'])->middleware('throttle:editing-comments')->name('editing.jobs.messages.store');
        Route::patch('jobs/{job}/messages/{message}', [EditingController::class, 'editMessage'])->middleware('throttle:editing-comments')->name('editing.jobs.messages.update');
        Route::delete('jobs/{job}/messages/{message}', [EditingController::class, 'removeMessage'])->middleware('throttle:editing-write')->name('editing.jobs.messages.destroy');

        Route::get('waves/{waveUlid}/settings', [EditingController::class, 'settings'])->name('editing.waves.settings.show');
        Route::put('waves/{waveUlid}/settings', [EditingController::class, 'saveSettings'])->middleware('throttle:editing-write')->name('editing.waves.settings.update');

        Route::get('brands/{brandUlid}/kit', [EditingController::class, 'kit'])->name('editing.kit.index');
        Route::post('brands/{brandUlid}/kit/uploads', [EditingController::class, 'kitStart'])->middleware('throttle:editing-kit')->name('editing.kit.uploads.start');
        Route::post('kit/uploads/{upload}/parts', [EditingController::class, 'kitParts'])->middleware('throttle:footage-parts')->name('editing.kit.uploads.parts');
        Route::get('kit/uploads/{upload}', [EditingController::class, 'kitResume'])->name('editing.kit.uploads.show');
        Route::post('kit/uploads/{upload}/complete', [EditingController::class, 'kitComplete'])->middleware('throttle:editing-write')->name('editing.kit.uploads.complete');
        Route::delete('kit/uploads/{upload}', [EditingController::class, 'kitAbort'])->middleware('throttle:editing-write')->name('editing.kit.uploads.abort');
        Route::delete('kit/{file}', [EditingController::class, 'kitRemove'])->middleware('throttle:editing-write')->name('editing.kit.destroy');
        Route::post('kit/{file}/link', [EditingController::class, 'kitLink'])->middleware('throttle:footage-link')->name('editing.kit.link');

        // PL-7.2: final ads (the job's upload page, the resumable upload of a version and its thumbnail, links, submit, deliverables).
        Route::get('jobs/{job}/ads', [EditingAdsController::class, 'page'])->name('editing.jobs.ads.index');
        Route::post('jobs/{job}/submit', [EditingAdsController::class, 'submit'])->middleware('throttle:editing-write')->name('editing.jobs.submit');
        Route::post('ads/{ad}/uploads', [EditingAdsController::class, 'start'])->middleware('throttle:editing-write')->name('editing.ads.uploads.start');
        Route::post('ad-uploads/{upload}/parts', [EditingAdsController::class, 'parts'])->middleware('throttle:footage-parts')->name('editing.ads.uploads.parts');
        Route::get('ad-uploads/{upload}', [EditingAdsController::class, 'resume'])->name('editing.ads.uploads.show');
        Route::post('ad-uploads/{upload}/complete', [EditingAdsController::class, 'complete'])->middleware('throttle:editing-write')->name('editing.ads.uploads.complete');
        Route::delete('ad-uploads/{upload}', [EditingAdsController::class, 'abort'])->middleware('throttle:editing-write')->name('editing.ads.uploads.abort');
        Route::post('versions/{version}/thumbnail', [EditingAdsController::class, 'thumbnailStart'])->middleware('throttle:editing-write')->name('editing.versions.thumbnail.start');
        Route::post('versions/{version}/thumbnail/complete', [EditingAdsController::class, 'thumbnailComplete'])->middleware('throttle:editing-write')->name('editing.versions.thumbnail.complete');
        Route::post('versions/{version}/thumbnail/link', [EditingAdsController::class, 'thumbnailLink'])->middleware('throttle:footage-link')->name('editing.versions.thumbnail.link');
        Route::post('versions/{version}/play', [EditingAdsController::class, 'play'])->middleware('throttle:footage-link')->name('editing.versions.play');
        Route::post('versions/{version}/download', [EditingAdsController::class, 'download'])->middleware('throttle:footage-link')->name('editing.versions.download');
        Route::get('waves/{waveUlid}/deliverables', [EditingAdsController::class, 'deliverables'])->name('editing.waves.deliverables');

        // PL-7.3: the review player (time-coded comments with drawings, a decision per ad) and the revision round.
        Route::get('jobs/{job}/review', [EditingReviewController::class, 'show'])->name('editing.jobs.review');
        Route::get('jobs/{job}/revisions', [EditingReviewController::class, 'revisions'])->name('editing.jobs.revisions');
        Route::post('jobs/{job}/resubmit', [EditingReviewController::class, 'resubmit'])->middleware('throttle:editing-write')->name('editing.jobs.resubmit');
        Route::get('versions/{version}/comments', [EditingReviewController::class, 'comments'])->name('editing.versions.comments.index');
        Route::post('versions/{version}/comments', [EditingReviewController::class, 'addComment'])->middleware('throttle:editing-comments')->name('editing.versions.comments.store');
        Route::post('comments/{comment}/replies', [EditingReviewController::class, 'reply'])->middleware('throttle:editing-comments')->name('editing.comments.replies.store');
        Route::patch('comments/{comment}', [EditingReviewController::class, 'editComment'])->middleware('throttle:editing-comments')->name('editing.comments.update');
        Route::delete('comments/{comment}', [EditingReviewController::class, 'removeComment'])->middleware('throttle:editing-write')->name('editing.comments.destroy');
        Route::post('comments/{comment}/done', [EditingReviewController::class, 'done'])->middleware('throttle:editing-write')->name('editing.comments.done');
        Route::delete('comments/{comment}/done', [EditingReviewController::class, 'undone'])->middleware('throttle:editing-write')->name('editing.comments.undone');
        Route::post('ads/{ad}/approve', [EditingReviewController::class, 'approve'])->middleware('throttle:editing-write')->name('editing.ads.approve');
        Route::post('ads/{ad}/changes', [EditingReviewController::class, 'changes'])->middleware('throttle:editing-write')->name('editing.ads.changes');
    });

/*
| Staging walk, part 4 (2026-12-21): a held job goes to the pool. The same tenant stack and prefix, but NOT on the editor wall's
| allow-list: an editor gets 404 before the controller (route class `agency_editor_refused`), so names start `editing-hold.`, never
| `editing.`. Admin and manager only, checked in the controller after the flag.
*/
Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}/editing')
    ->group(function (): void {
        Route::post('jobs/{job}/release', [EditingController::class, 'release'])->middleware('throttle:editing-write')->name('editing-hold.release');
        Route::post('waves/{waveUlid}/release', [EditingController::class, 'releaseMany'])->middleware('throttle:editing-write')->name('editing-hold.release-many');
    });

/*
| PL-8 (plan §4.1): client batches, AGENCY side. The same tenant stack and prefix, but NOT on the editor wall's allow-list: an editor
| gets 404 before the controller (route class `agency_editor_refused`). Names start `client-batches.`, never `editing.`. Each action
| checks `client_ad_review_enabled` (and everything it needs) first: 404 `not_found` when off.
*/
Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}/editing')
    ->group(function (): void {
        Route::get('waves/{wave}/client-batches', [ClientAdBatchController::class, 'index'])->name('client-batches.index');
        Route::post('waves/{wave}/client-batches', [ClientAdBatchController::class, 'store'])->middleware('throttle:editing-write')->name('client-batches.store');
        Route::get('client-batches/{batch}', [ClientAdBatchController::class, 'show'])->name('client-batches.show');
        Route::put('client-batches/{batch}/downloads', [ClientAdBatchController::class, 'downloads'])->middleware('throttle:editing-write')->name('client-batches.downloads');
        Route::post('client-batches/{batch}/withdraw', [ClientAdBatchController::class, 'withdraw'])->middleware('throttle:editing-write')->name('client-batches.withdraw');
        // PL-8 walk ruling R.6.9: "Preview as client" (read only; the second is a POST because it carries the message to the brand).
        Route::get('client-batches/{batch}/preview', [ClientAdBatchController::class, 'preview'])->name('client-batches.preview');
        Route::post('waves/{wave}/client-batches/preview', [ClientAdBatchController::class, 'previewNew'])->name('client-batches.preview-new');
        // PL-8 Stage 1 Part 2: the brand's feedback, the agency's replies in the client conversation, Send to editor, Send again, the ad library.
        Route::get('client-batches/{batch}/feedback', [ClientAdBatchController::class, 'feedback'])->name('client-batches.feedback');
        Route::get('client-batches/{batch}/items/{item}/client-comments', [ClientAdBatchController::class, 'clientComments'])->name('client-batches.client-comments');
        Route::post('client-comments/{comment}/replies', [ClientAdBatchController::class, 'reply'])->middleware('throttle:editing-comments')->name('client-batches.reply');
        Route::post('client-submissions/{submission}/send-to-editor', [ClientAdBatchController::class, 'sendToEditor'])->middleware('throttle:editing-write')->name('client-batches.send-to-editor');
        Route::post('client-batches/{batch}/send-again', [ClientAdBatchController::class, 'sendAgain'])->middleware('throttle:editing-write')->name('client-batches.send-again');
        Route::get('brands/{brand}/ad-library', [ClientAdBatchController::class, 'library'])->name('client-batches.library');
        Route::post('ad-library/{item}/play', [ClientAdBatchController::class, 'libraryPlay'])->middleware('throttle:footage-link')->name('client-batches.library.play');
        Route::post('ad-library/{item}/download', [ClientAdBatchController::class, 'libraryDownload'])->middleware('throttle:footage-link')->name('client-batches.library.download');
    });

/*
| PL-8X (pl-8x-plan.md §3): where a wave stands, in one read that writes nothing. Agency side only: the name is NOT on the editor wall's
| allow-list (route class `agency_editor_refused`). `{brand}` and `{wave}` are plain ulids, looked up after the flag and the role.
*/
Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}')
    ->group(function (): void {
        Route::get('brands/{brand}/waves/{wave}/progress', [WaveProgressController::class, 'show'])->name('wave-progress.show');
    });
