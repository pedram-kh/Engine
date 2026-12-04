<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Enums\DraftReviewStatus;
use App\Modules\Campaigns\Exceptions\AssignmentTransitionException;
use App\Modules\Campaigns\Http\Resources\CampaignDraftResource;
use App\Modules\Campaigns\Http\Resources\CampaignPostedContentResource;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Models\CampaignDraft;
use App\Modules\Campaigns\Models\CampaignPostedContent;
use App\Modules\Campaigns\Services\AssignmentOfferAttachmentUploadService;
use App\Modules\Campaigns\Services\AssignmentOfferLock;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Handoff\HandoffAssignmentNode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The AGENCY-side review surface for a campaign assignment (Sprint 9 Chunk 2) —
 * the review half of the submission→review seam. Per-action endpoints (D-4):
 *
 *   GET  …/assignments/{assignment}                   show (D-7, the drawer read)
 *   POST …/assignments/{assignment}/approve           draft_submitted → approved
 *   POST …/assignments/{assignment}/request-revision  draft_submitted → revision_requested
 *   POST …/assignments/{assignment}/reject            draft_submitted → rejected (terminal)
 *
 * Authz is the `review` ability (admin + manager + staff, D-6). Each action
 * orchestrates, in ONE transaction (D-4): write the latest draft's review
 * trail (`reviewed_at` / `reviewed_by_user_id` / `review_status` /
 * `review_feedback` — the column-only fields Chunk 1 shipped) BEFORE driving
 * the machine, so the notification listener sees the persisted feedback. The
 * machine remains the sole status authority; its typed exceptions map to 422.
 */
final class CampaignAssignmentReviewController
{
    /**
     * GET /api/v1/agencies/{agency}/campaigns/{campaign}/assignments/{assignment}
     *
     * The agency-side detail (D-7): the assignment + its full draft version
     * history + any posted content (reusing the Chunk 1 resources with their
     * signed media URLs). Read-only.
     */
    public function show(Request $request, Agency $agency, Campaign $campaign, CampaignAssignment $assignment): JsonResponse
    {
        $this->assertBelongsToAgency($campaign, $agency);
        $this->assertAssignmentBelongsToCampaign($assignment, $campaign);
        Gate::authorize('review', $campaign);

        $assignment->loadMissing(['creator:id,ulid,display_name,erased_at', 'campaign:id,ulid,name,brand_id', 'campaign.brand:id,name']);

        $drafts = CampaignDraft::query()
            ->where('assignment_id', $assignment->id)
            ->orderByDesc('version')
            ->get();

        $posted = CampaignPostedContent::query()
            ->where('assignment_id', $assignment->id)
            ->orderByDesc('id')
            ->get();

        $campaignModel = $assignment->campaign;
        $offerLock = app(AssignmentOfferLock::class)->evaluate($assignment);

        return response()->json([
            'data' => [
                'id' => $assignment->ulid,
                'type' => 'campaign_assignment',
                'attributes' => [
                    'status' => $assignment->status->value,
                    'agreed_fee_minor_units' => $assignment->agreed_fee_minor_units,
                    'agreed_fee_currency' => $assignment->agreed_fee_currency,
                    // Invite-offer context (board-drawer detail facelift) —
                    // the same block CampaignAssignmentResource emits, so the
                    // drawer can show the terms the invitation was sent with.
                    // The attachment URL is a short-lived signed GET minted
                    // here, inheriting this surface's review authz (AH-004).
                    // AH-118 — same verdict the list payload carries.
                    'offer_edit_locked' => $offerLock !== null,
                    'offer_edit_lock_reason' => $offerLock?->value,
                    'fee_per' => $assignment->fee_per,
                    'offer_description' => $assignment->offer_description,
                    'offer_attachment' => $assignment->offer_attachment_path !== null ? [
                        'name' => $assignment->offer_attachment_name,
                        'mime_type' => $assignment->offer_attachment_mime,
                        'size_bytes' => $assignment->offer_attachment_size_bytes,
                        'url' => AssignmentOfferAttachmentUploadService::signedViewUrl($assignment->offer_attachment_path),
                    ] : null,
                    'invited_at' => $assignment->invited_at?->toIso8601String(),
                    'posting_due_at' => $assignment->posting_due_at?->toIso8601String(),
                    'submitted_draft_at' => $assignment->submitted_draft_at?->toIso8601String(),
                    'approved_at' => $assignment->approved_at?->toIso8601String(),
                    'posted_at' => $assignment->posted_at?->toIso8601String(),
                    'verified_live_at' => $assignment->verified_live_at?->toIso8601String(),
                    'creator' => $assignment->creator !== null ? [
                        'id' => $assignment->creator->ulid,
                        'display_name' => $assignment->creator->display_name,
                        'is_erased' => $assignment->creator->isErased(),
                    ] : null,
                    'campaign' => $campaignModel !== null ? [
                        'id' => $campaignModel->ulid,
                        'name' => $campaignModel->name,
                        'brand_name' => $campaignModel->brand?->name,
                    ] : null,
                    // PL-6.2 F3: a wave campaign with the hand-off on: the wave status, the brief's state and its dates (the drawer's Detail tab).
                    // Absent for a normal campaign and with the flag off.
                ] + (($waveHandoff = HandoffAssignmentNode::for($assignment, $request->user() !== null && CurrentAgencyRole::canManage($request->user()))) === null ? [] : ['wave_handoff' => $waveHandoff]),
                'relationships' => [
                    'drafts' => CampaignDraftResource::collection($drafts)->resolve($request),
                    'posted_content' => CampaignPostedContentResource::collection($posted)->resolve($request),
                ],
            ],
        ]);
    }

    /**
     * POST …/assignments/{assignment}/approve — no feedback (D-5).
     */
    public function approve(Request $request, Agency $agency, Campaign $campaign, CampaignAssignment $assignment, CampaignAssignmentStateMachine $machine): JsonResponse
    {
        return $this->review($request, $agency, $campaign, $assignment, $machine, DraftReviewStatus::Approved, null);
    }

    /**
     * POST …/assignments/{assignment}/request-revision — feedback REQUIRED (D-5).
     */
    public function requestRevision(Request $request, Agency $agency, Campaign $campaign, CampaignAssignment $assignment, CampaignAssignmentStateMachine $machine): JsonResponse
    {
        $validated = $request->validate([
            'review_feedback' => ['required', 'string', 'max:5000'],
        ]);

        return $this->review($request, $agency, $campaign, $assignment, $machine, DraftReviewStatus::RevisionRequested, (string) $validated['review_feedback']);
    }

    /**
     * POST …/assignments/{assignment}/reject — reason REQUIRED (D-5); terminal (D-1).
     */
    public function reject(Request $request, Agency $agency, Campaign $campaign, CampaignAssignment $assignment, CampaignAssignmentStateMachine $machine): JsonResponse
    {
        $validated = $request->validate([
            'review_feedback' => ['required', 'string', 'max:5000'],
        ]);

        return $this->review($request, $agency, $campaign, $assignment, $machine, DraftReviewStatus::Rejected, (string) $validated['review_feedback']);
    }

    /**
     * The shared orchestration: authz → resolve the latest draft → in one
     * transaction write the review trail then drive the machine. The machine's
     * source guard fail-closes a non-`draft_submitted` assignment (mapped 422).
     */
    private function review(
        Request $request,
        Agency $agency,
        Campaign $campaign,
        CampaignAssignment $assignment,
        CampaignAssignmentStateMachine $machine,
        DraftReviewStatus $reviewStatus,
        ?string $feedback,
    ): JsonResponse {
        $this->assertBelongsToAgency($campaign, $agency);
        $this->assertAssignmentBelongsToCampaign($assignment, $campaign);
        Gate::authorize('review', $campaign);

        /** @var User $actor */
        $actor = $request->user();

        // Fail-closed at the HTTP layer too (the machine guards again): only a
        // submitted draft is reviewable. A clearer 422 than the raw machine code.
        if ($assignment->status !== AssignmentStatus::DraftSubmitted) {
            return ErrorResponse::single(
                $request,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'assignment.not_reviewable',
                'This assignment has no draft awaiting review.',
            );
        }

        $draft = CampaignDraft::query()
            ->where('assignment_id', $assignment->id)
            ->orderByDesc('version')
            ->first();

        if ($draft === null) {
            return ErrorResponse::single(
                $request,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'assignment.no_draft',
                'No draft was found for this assignment.',
            );
        }

        // AH-069 D3 — read the POLICY here, from the route-bound campaign already
        // in hand, and hand the machine a decision rather than a lookup. The
        // machine's `completeOnApproval()` deliberately has no campaign read of
        // its own: one place decides, so there is no second reader to disagree.
        $completesOnApproval = $reviewStatus === DraftReviewStatus::Approved
            && ! $campaign->creator_posts_content;

        try {
            DB::transaction(function () use ($draft, $assignment, $machine, $actor, $reviewStatus, $feedback, $completesOnApproval): void {
                // Write the review trail FIRST (column-only fields shipped in
                // Chunk 1) so the transition event's notification listener reads
                // the persisted feedback.
                $draft->review_status = $reviewStatus;
                $draft->reviewed_at = now();
                $draft->reviewed_by_user_id = $actor->id;
                $draft->review_feedback = $feedback;
                $draft->save();

                $context = ['draft_id' => $draft->ulid, 'version' => $draft->version];

                match ($reviewStatus) {
                    DraftReviewStatus::Approved => $this->approveDraft($machine, $assignment, $actor, $context, $completesOnApproval),
                    DraftReviewStatus::RevisionRequested => $machine->requestRevision($assignment, $actor, $context),
                    DraftReviewStatus::Rejected => $machine->rejectDraft($assignment, (string) $feedback, $actor, $context),
                    DraftReviewStatus::Pending => null,
                };
            });
        } catch (AssignmentTransitionException $e) {
            return ErrorResponse::single(
                $request,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $e->errorCode,
                $e->getMessage(),
            );
        }

        return response()->json([
            'data' => (new CampaignDraftResource($draft->fresh() ?? $draft))->resolve($request),
            'meta' => ['code' => $this->metaCode($reviewStatus)],
        ]);
    }

    /**
     * The approval, plus the AH-069 completion chain when the campaign hands off
     * at approval (D3).
     *
     * Both transitions run inside the caller's transaction — this method opens
     * none of its own. That is the whole safety argument: if the second commit
     * throws, the first is rolled back with it and the assignment is still
     * `draft_submitted` with an unreviewed draft. There is no state in which an
     * assignment is approved-but-half-completed, and none in which the draft
     * carries a review the assignment never got.
     *
     * The `completes_on_approval` context flag (Q3) rides the APPROVAL, not the
     * completion, because it exists for the approval's own listener: it tells
     * SendAssignmentNotifications to suppress the draft-approved EMAIL, since the
     * completion mail arriving a moment later carries the news. The flag lands in
     * the approval's audit metadata too, which is how the trail explains why one
     * mail is missing. Its ABSENCE is the normal case and changes nothing.
     *
     * @param  array<string, mixed>  $context
     */
    private function approveDraft(
        CampaignAssignmentStateMachine $machine,
        CampaignAssignment $assignment,
        User $actor,
        array $context,
        bool $completesOnApproval,
    ): void {
        $machine->approve(
            $assignment,
            $actor,
            $completesOnApproval ? [...$context, 'completes_on_approval' => true] : $context,
        );

        if ($completesOnApproval) {
            $machine->completeOnApproval($assignment, $actor, $context);
        }
    }

    private function metaCode(DraftReviewStatus $status): string
    {
        return match ($status) {
            DraftReviewStatus::Approved => 'assignment.draft_approved',
            DraftReviewStatus::RevisionRequested => 'assignment.revision_requested',
            DraftReviewStatus::Rejected => 'assignment.draft_rejected',
            DraftReviewStatus::Pending => 'assignment.draft_pending',
        };
    }

    private function assertBelongsToAgency(Campaign $campaign, Agency $agency): void
    {
        if ($campaign->agency_id !== $agency->id) {
            abort(404);
        }
    }

    private function assertAssignmentBelongsToCampaign(CampaignAssignment $assignment, Campaign $campaign): void
    {
        if ($assignment->campaign_id !== $campaign->id) {
            abort(404);
        }
    }
}
