<?php

declare(strict_types=1);

use App\Modules\Portal\Http\Controllers\AgencyFileRequestController;
use App\Modules\Portal\Http\Controllers\ClientAccessController;
use App\Modules\Portal\Http\Controllers\ClientPreviewController;
use App\Modules\Portal\Http\Controllers\ClientSharingController;
use App\Modules\Portal\Http\Controllers\PortalAdsController;
use App\Modules\Portal\Http\Controllers\PortalAnswerController;
use App\Modules\Portal\Http\Controllers\PortalAuthController;
use App\Modules\Portal\Http\Controllers\PortalCommentController;
use App\Modules\Portal\Http\Controllers\PortalFilesController;
use App\Modules\Portal\Http\Controllers\PortalHomeController;
use App\Modules\Portal\Http\Controllers\PortalImageController;
use App\Modules\Portal\Http\Controllers\PortalTeamController;
use App\Modules\Portal\Http\Controllers\PortalWaveController;
use App\Modules\Portal\Http\Middleware\EnsurePortalAccess;
use App\Modules\Portal\Http\Middleware\SetPortalTenancy;
use App\Modules\Portal\Questionnaire\Http\Controllers\AgencyQuestionnaireController;
use App\Modules\Portal\Questionnaire\Http\Controllers\PortalQuestionnaireController;
use Illuminate\Support\Facades\Route;

/*
 * PL-4 portal routes. Every route here lives under `api/v1/portal` (that prefix is what UsePortalSession keys on).
 * The portal route table is pinned by a test: a route added here must be added there on purpose.
 */

// The portal's own CSRF preflight: starts the portal session and sets the XSRF cookie (the same job as Sanctum's
// `sanctum/csrf-cookie` for the other SPAs, on a path the portal session swap can see without sniffing Origin).
Route::prefix('portal')->group(function (): void {
    Route::get('csrf-cookie', static fn () => response()->noContent())->name('portal.csrf-cookie');

    // Signed out: the one way in (an email and a one-time code). Same answers for listed and unlisted addresses.
    Route::post('code/request', [PortalAuthController::class, 'requestCode'])->name('portal.code.request');
    Route::post('code/verify', [PortalAuthController::class, 'verifyCode'])->name('portal.code.verify');

    // Signed in: a person, a live device, a reachable brand and agency, the flag on (EnsurePortalAccess, every request).
    Route::middleware([EnsurePortalAccess::class, SetPortalTenancy::class])->group(function (): void {
        Route::get('me', [PortalAuthController::class, 'me'])->name('portal.me');
        Route::post('sign-out', [PortalAuthController::class, 'signOut'])->name('portal.sign-out');

        // PL-4.2: what the agency shared. Every key is resolved through the person's own brand; a miss is one fixed 404.
        Route::get('waves', [PortalWaveController::class, 'waves'])->name('portal.waves');
        Route::get('waves/{wave}', [PortalWaveController::class, 'wave'])->name('portal.wave');
        Route::get('waves/{wave}/usps', [PortalWaveController::class, 'usps'])->name('portal.usps');
        Route::get('waves/{wave}/markets/{market}/personas', [PortalWaveController::class, 'personas'])->name('portal.personas');
        Route::get('waves/{wave}/markets/{market}/matrix', [PortalWaveController::class, 'matrix'])->name('portal.matrix');
        Route::get('waves/{wave}/markets/{market}/concepts', [PortalWaveController::class, 'concepts'])->name('portal.concepts');
        Route::get('waves/{wave}/markets/{market}/creators', [PortalWaveController::class, 'creators'])->name('portal.creators');
        Route::get('waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}', [PortalWaveController::class, 'script'])->name('portal.script');

        // PL-5.1 S8: comments. The list is a read; every write is a POST behind a named rate limit.
        Route::get('waves/{wave}/comments', [PortalCommentController::class, 'index'])->name('portal.comments.index');
        Route::middleware('throttle:portal-comments')->group(function (): void {
            Route::post('waves/{wave}/comments', [PortalCommentController::class, 'store'])->name('portal.comments.store');
            Route::post('waves/{wave}/comments/{comment}/replies', [PortalCommentController::class, 'reply'])->name('portal.comments.reply');
            Route::post('waves/{wave}/comments/{comment}/edit', [PortalCommentController::class, 'update'])->name('portal.comments.edit');
            Route::post('waves/{wave}/comments/{comment}/delete', [PortalCommentController::class, 'destroy'])->name('portal.comments.delete');
            Route::post('waves/{wave}/comments/{comment}/resolve', [PortalCommentController::class, 'resolveThread'])->name('portal.comments.resolve');
            Route::post('waves/{wave}/comments/{comment}/reopen', [PortalCommentController::class, 'reopen'])->name('portal.comments.reopen');
        });

        // PL-5.1 S6: what the person answers. POST only; the target is resolved like the reads (one fixed 404); named rate limit.
        Route::middleware('throttle:portal-answers')->group(function (): void {
            Route::post('waves/{wave}/markets/{market}/concepts/{concept}/answer', [PortalAnswerController::class, 'concept'])->name('portal.concept.answer');
            Route::post('waves/{wave}/markets/{market}/creators/{creator}/answer', [PortalAnswerController::class, 'creator'])->name('portal.creator.answer');
            Route::post('waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}/answer', [PortalAnswerController::class, 'script'])->name('portal.script.answer');
            Route::post('waves/{wave}/usps/answer', [PortalAnswerController::class, 'usps'])->name('portal.usps.answer');
            Route::post('waves/{wave}/markets/{market}/personas/answer', [PortalAnswerController::class, 'personas'])->name('portal.personas.answer');
            Route::post('waves/{wave}/markets/{market}/matrix/answer', [PortalAnswerController::class, 'matrix'])->name('portal.matrix.answer');
        });

        // PL-6X.1: the onboarding questionnaire of the person's own brand. Behind `client_onboarding_enabled` (the fixed 404 when off, and before
        // "Send questionnaire"). Reads are GET; every write is POST behind a named rate limit. The brand is the person's, never a parameter.
        Route::get('questionnaire', [PortalQuestionnaireController::class, 'show'])->name('portal.questionnaire');
        Route::get('questionnaire/comments', [PortalQuestionnaireController::class, 'comments'])->name('portal.questionnaire.comments');
        Route::get('questionnaire/uploads/{upload}', [PortalQuestionnaireController::class, 'resumeFile'])->name('portal.questionnaire.upload.resume');
        Route::middleware('throttle:portal-questionnaire')->group(function (): void {
            Route::post('questionnaire/questions/{question}/answer', [PortalQuestionnaireController::class, 'answer'])->name('portal.questionnaire.answer');
            Route::post('questionnaire/submit', [PortalQuestionnaireController::class, 'submit'])->name('portal.questionnaire.submit');
        });
        Route::middleware('throttle:portal-questionnaire-files')->group(function (): void {
            Route::post('questionnaire/questions/{question}/files', [PortalQuestionnaireController::class, 'startFile'])->name('portal.questionnaire.file.start');
            Route::post('questionnaire/uploads/{upload}/parts', [PortalQuestionnaireController::class, 'signParts'])->name('portal.questionnaire.upload.parts');
            Route::post('questionnaire/uploads/{upload}/complete', [PortalQuestionnaireController::class, 'completeFile'])->name('portal.questionnaire.upload.complete');
            Route::post('questionnaire/uploads/{upload}/abort', [PortalQuestionnaireController::class, 'abortFile'])->name('portal.questionnaire.upload.abort');
            Route::post('questionnaire/files/{file}/remove', [PortalQuestionnaireController::class, 'removeFile'])->name('portal.questionnaire.file.remove');
            Route::get('questionnaire/files/{file}/download', [PortalQuestionnaireController::class, 'downloadFile'])->name('portal.questionnaire.file.download');
        });
        Route::middleware('throttle:portal-comments')->group(function (): void {
            Route::post('questionnaire/questions/{question}/comments', [PortalQuestionnaireController::class, 'postComment'])->name('portal.questionnaire.comments.store');
            Route::post('questionnaire/comments/{comment}/edit', [PortalQuestionnaireController::class, 'editComment'])->name('portal.questionnaire.comments.edit');
            Route::post('questionnaire/comments/{comment}/delete', [PortalQuestionnaireController::class, 'deleteComment'])->name('portal.questionnaire.comments.delete');
            Route::post('questionnaire/comments/{comment}/resolve', [PortalQuestionnaireController::class, 'resolveComment'])->name('portal.questionnaire.comments.resolve');
            Route::post('questionnaire/comments/{comment}/reopen', [PortalQuestionnaireController::class, 'reopenComment'])->name('portal.questionnaire.comments.reopen');
        });

        // Staging walk C1: this person has read the agency's replies on a question (the mark on Home goes away for them only).
        Route::post('questionnaire/questions/{question}/replies-read', [PortalQuestionnaireController::class, 'repliesRead'])->middleware('throttle:portal-replies-read')->name('portal.questionnaire.replies-read');

        // PL-6X.2: Team. Behind `client_onboarding_enabled` (the fixed 404 when off). The brand is the person's, never a parameter.
        // PL-6X.2: the Home read: what needs this person (questionnaire, answers to approve, file requests, the kick-off link) and the wave list.
        Route::get('home', [PortalHomeController::class, 'index'])->name('portal.home');
        Route::get('team', [PortalTeamController::class, 'index'])->name('portal.team');
        Route::post('team/invitations', [PortalTeamController::class, 'invite'])->middleware('throttle:portal-team-write')->name('portal.team.invite');

        // PL-6X.2: Files. Reads are GET; every write is POST behind a named rate limit. The brand is the person's, never a parameter.
        Route::get('files', [PortalFilesController::class, 'index'])->name('portal.files');
        Route::get('files/uploads/{upload}', [PortalFilesController::class, 'resume'])->name('portal.files.upload.resume');
        Route::middleware('throttle:portal-files')->group(function (): void {
            Route::post('files/uploads', [PortalFilesController::class, 'start'])->name('portal.files.upload.start');
            Route::post('files/uploads/{upload}/parts', [PortalFilesController::class, 'signParts'])->name('portal.files.upload.parts');
            Route::post('files/uploads/{upload}/complete', [PortalFilesController::class, 'complete'])->name('portal.files.upload.complete');
            Route::post('files/uploads/{upload}/abort', [PortalFilesController::class, 'abort'])->name('portal.files.upload.abort');
            Route::post('files/{file}/remove', [PortalFilesController::class, 'remove'])->name('portal.files.remove');
            Route::get('files/{file}/download', [PortalFilesController::class, 'download'])->name('portal.files.download');
        });

        // PL-8 Stage 1 Part 1: the ads the agency sent to the person's brand. Behind `client_ad_review_enabled` (the fixed 404 when off). Every id
        // is resolved through the person's own brand and the batch being with the client (ClientAdWall); play answers a short signed link of the
        // SENT version only (RQ12). Submit, download and the library are Part 2.
        Route::get('ads/batches', [PortalAdsController::class, 'batches'])->name('portal.ads.batches');
        Route::get('ads/batches/{batch}', [PortalAdsController::class, 'batch'])->name('portal.ads.batch');
        Route::get('ads/batches/{batch}/creators/{creator}', [PortalAdsController::class, 'creator'])->name('portal.ads.creator');
        Route::get('ads/items/{item}', [PortalAdsController::class, 'item'])->name('portal.ads.item');
        Route::get('ads/items/{item}/comments', [PortalAdsController::class, 'comments'])->name('portal.ads.comments');
        Route::post('ads/items/{item}/play', [PortalAdsController::class, 'play'])->middleware('throttle:portal-ads-media')->name('portal.ads.play');
        Route::middleware('throttle:portal-comments')->group(function (): void {
            Route::post('ads/items/{item}/comments', [PortalAdsController::class, 'addComment'])->name('portal.ads.comments.store');
            Route::post('client-comments/{comment}/replies', [PortalAdsController::class, 'reply'])->name('portal.ads.comments.reply');
            Route::post('client-comments/{comment}/edit', [PortalAdsController::class, 'editComment'])->name('portal.ads.comments.edit');
            Route::post('client-comments/{comment}/delete', [PortalAdsController::class, 'deleteComment'])->name('portal.ads.comments.delete');
        });
        // Staging walk C14: this person has read the agency's replies on a sent ad.
        Route::post('ads/items/{item}/replies-read', [PortalAdsController::class, 'repliesRead'])->middleware('throttle:portal-replies-read')->name('portal.ads.replies-read');
        Route::post('ads/items/{item}/decision', [PortalAdsController::class, 'decide'])->middleware('throttle:portal-answers')->name('portal.ads.decision');
        // PL-8 Stage 1 Part 2: Submit (one per sending, retry-safe by request id), the download of an approved item (5 minutes, a neutral
        // file name, the batch's switch), and the brand's ad library (play; download only where the batch's switch allows it, RQ8).
        Route::post('ads/batches/{batch}/submit', [PortalAdsController::class, 'submit'])->middleware('throttle:portal-ads-submit')->name('portal.ads.submit');
        Route::post('ads/items/{item}/download', [PortalAdsController::class, 'download'])->middleware('throttle:portal-ads-media')->name('portal.ads.download');
        Route::get('ads/library', [PortalAdsController::class, 'library'])->name('portal.ads.library');
        Route::post('ads/library/{item}/play', [PortalAdsController::class, 'libraryPlay'])->middleware('throttle:portal-ads-media')->name('portal.ads.library.play');
        Route::post('ads/library/{item}/download', [PortalAdsController::class, 'libraryDownload'])->middleware('throttle:portal-ads-media')->name('portal.ads.library.download');

        // Images: streamed on every request, the whole chain re-checked each time (ruling 13).
        $img = 'waves/{wave}/markets/{market}';
        Route::get($img.'/concepts/{concept}/images/{image}/file', [PortalImageController::class, 'conceptFile'])->name('portal.concept-image');
        Route::get($img.'/concepts/{concept}/images/{image}/thumbnail', [PortalImageController::class, 'conceptThumbnail'])->name('portal.concept-image-thumbnail');
        Route::get($img.'/creators/{creator}/scripts/{script}/images/{image}/file', [PortalImageController::class, 'scriptFile'])->name('portal.script-image');
        Route::get($img.'/creators/{creator}/scripts/{script}/images/{image}/thumbnail', [PortalImageController::class, 'scriptThumbnail'])->name('portal.script-image-thumbnail');
        Route::get($img.'/creators/{creator}/photo', [PortalImageController::class, 'photo'])->name('portal.creator-photo');
    });
});

/*
 * AGENCY side (PL-4.1 S4): client access on a brand. The standard tenant stack, nested under the brand, NOT under the
 * `portal` prefix (these are agency sessions). Every action checks `portal_enabled` first (404), then brand ownership
 * (404), then the role (403). See docs/security/tenancy.md §3.
 */
Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}')
    ->group(function (): void {
        Route::get('brands/{brand}/client-access', [ClientAccessController::class, 'index'])->withTrashed()->name('client-access.index');
        Route::post('brands/{brand}/client-access/people', [ClientAccessController::class, 'store'])->withTrashed()->name('client-access.people.store');
        Route::post('brands/{brand}/client-access/people/{person}/resend', [ClientAccessController::class, 'resend'])->withTrashed()->name('client-access.people.resend');
        Route::post('brands/{brand}/client-access/people/{person}/restore', [ClientAccessController::class, 'restore'])->withTrashed()->name('client-access.people.restore');
        Route::delete('brands/{brand}/client-access/people/{person}/access', [ClientAccessController::class, 'removeAccess'])->withTrashed()->name('client-access.people.remove-access');
        Route::delete('brands/{brand}/client-access/people/{person}', [ClientAccessController::class, 'destroy'])->withTrashed()->name('client-access.people.destroy');

        // PL-6X.2: file requests on a brand. The flag (404), the brand of this agency (404), then the role (403): any role reads; admin and manager ask and withdraw.
        Route::get('brands/{brand}/file-requests', [AgencyFileRequestController::class, 'index'])->withTrashed()->name('file-requests.index');
        Route::post('brands/{brand}/file-requests', [AgencyFileRequestController::class, 'store'])->withTrashed()->name('file-requests.store');
        Route::post('brands/{brand}/file-requests/{fileRequest}/withdraw', [AgencyFileRequestController::class, 'withdraw'])->withTrashed()->name('file-requests.withdraw');

        // PL-6X.1: the onboarding questionnaire of a brand (agency side). Flag (404), brand (404), then the role (403).
        Route::get('brands/{brand}/questionnaire', [AgencyQuestionnaireController::class, 'show'])->withTrashed()->name('questionnaire.show');
        Route::post('brands/{brand}/questionnaire/send', [AgencyQuestionnaireController::class, 'send'])->withTrashed()->name('questionnaire.send');
        Route::put('brands/{brand}/client-settings/booking-link', [AgencyQuestionnaireController::class, 'bookingLink'])->withTrashed()->name('questionnaire.booking-link');
        Route::put('brands/{brand}/client-settings/contacts', [AgencyQuestionnaireController::class, 'contacts'])->withTrashed()->name('questionnaire.contacts');
        Route::post('brands/{brand}/waves/{wave}/questionnaire/usps', [AgencyQuestionnaireController::class, 'useUsps'])->withTrashed()->name('questionnaire.use-usps');
        Route::get('brands/{brand}/questionnaire/comments', [AgencyQuestionnaireController::class, 'comments'])->withTrashed()->name('questionnaire.comments');
        Route::post('brands/{brand}/questionnaire/questions/{question}/comments', [AgencyQuestionnaireController::class, 'postComment'])->withTrashed()->name('questionnaire.comments.store');
        Route::post('brands/{brand}/questionnaire/comments/{comment}/edit', [AgencyQuestionnaireController::class, 'editComment'])->withTrashed()->name('questionnaire.comments.edit');
        Route::post('brands/{brand}/questionnaire/comments/{comment}/delete', [AgencyQuestionnaireController::class, 'deleteComment'])->withTrashed()->name('questionnaire.comments.delete');
        Route::post('brands/{brand}/questionnaire/comments/{comment}/resolve', [AgencyQuestionnaireController::class, 'resolveComment'])->withTrashed()->name('questionnaire.comments.resolve');
        Route::post('brands/{brand}/questionnaire/comments/{comment}/reopen', [AgencyQuestionnaireController::class, 'reopenComment'])->withTrashed()->name('questionnaire.comments.reopen');
        Route::post('brands/{brand}/questionnaire/comments/{comment}/remove-text', [AgencyQuestionnaireController::class, 'removeCommentText'])->withTrashed()->name('questionnaire.comments.remove-text');

        // PL-4.2: what the agency shares with the brand's people, per wave (S3). Four flags (404), brand, wave, then the role.
        Route::get('brands/{brand}/waves/{wave}/client-sharing', [ClientSharingController::class, 'show'])->withTrashed()->name('client-sharing.show');
        Route::put('brands/{brand}/waves/{wave}/client-sharing/sections', [ClientSharingController::class, 'section'])->withTrashed()->name('client-sharing.section');
        Route::put('brands/{brand}/waves/{wave}/client-sharing/creators/{slot}', [ClientSharingController::class, 'creator'])->withTrashed()->name('client-sharing.creator');
        Route::put('brands/{brand}/waves/{wave}/client-sharing/concepts/{concept}', [ClientSharingController::class, 'concept'])->withTrashed()->name('client-sharing.concept');
        Route::post('brands/{brand}/waves/{wave}/client-notify', [ClientSharingController::class, 'notify'])->withTrashed()->name('client-sharing.notify');

        // PL-4.2 (S7): PREVIEW AS CLIENT. The same builder as the portal, on the agency stack: any agency role, no client session, never a "seen" row.
        Route::get('brands/{brand}/client-preview', [ClientPreviewController::class, 'home'])->withTrashed()->name('client-preview.home');
        Route::prefix('brands/{brand}/waves/{wave}/client-preview')->group(function (): void {
            Route::get('/', [ClientPreviewController::class, 'wave'])->withTrashed()->name('client-preview.wave');
            Route::get('usps', [ClientPreviewController::class, 'usps'])->withTrashed()->name('client-preview.usps');
            Route::get('markets/{market}/personas', [ClientPreviewController::class, 'personas'])->withTrashed()->name('client-preview.personas');
            Route::get('markets/{market}/matrix', [ClientPreviewController::class, 'matrix'])->withTrashed()->name('client-preview.matrix');
            Route::get('markets/{market}/concepts', [ClientPreviewController::class, 'concepts'])->withTrashed()->name('client-preview.concepts');
            Route::get('markets/{market}/creators', [ClientPreviewController::class, 'creators'])->withTrashed()->name('client-preview.creators');
            Route::get('markets/{market}/creators/{creator}/scripts/{script}', [ClientPreviewController::class, 'script'])->withTrashed()->name('client-preview.script');
            Route::get('markets/{market}/concepts/{concept}/images/{image}/file', [ClientPreviewController::class, 'conceptFile'])->withTrashed()->name('client-preview.concept-image');
            Route::get('markets/{market}/concepts/{concept}/images/{image}/thumbnail', [ClientPreviewController::class, 'conceptThumbnail'])->withTrashed()->name('client-preview.concept-image-thumbnail');
            Route::get('markets/{market}/creators/{creator}/scripts/{script}/images/{image}/file', [ClientPreviewController::class, 'scriptFile'])->withTrashed()->name('client-preview.script-image');
            Route::get('markets/{market}/creators/{creator}/scripts/{script}/images/{image}/thumbnail', [ClientPreviewController::class, 'scriptThumbnail'])->withTrashed()->name('client-preview.script-image-thumbnail');
            Route::get('markets/{market}/creators/{creator}/photo', [ClientPreviewController::class, 'photo'])->withTrashed()->name('client-preview.creator-photo');
        });
    });
