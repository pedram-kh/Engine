<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Events\AssignmentTransitioned;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\JobPostedFanOutService;
use App\Modules\Creators\Database\Factories\CreatorFactory;
use App\Modules\Creators\Enums\RelationshipStatus;
use App\Modules\Creators\Features\ApplicationNotificationsEnabled;
use App\Modules\Creators\Features\AssignmentOfferEditEnabled;
use App\Modules\Creators\Features\JobPostedNotificationsEnabled;
use App\Modules\Creators\Features\MissingCreatorMailsEnabled;
use App\Modules\Creators\Features\PostVerifiedMailEnabled;
use App\Modules\Creators\Models\Contract;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingNotifier;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Models\RelationshipThread;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Strategy\Handoff\HandoffNotifier;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Services\ClientActivityNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Fixtures\JobsBoard\CreatorJobFixture;
use Tests\Support\CreatorFixtures;
use Tests\Support\NotificationRouteKeys;
use Tests\Support\Pl61Fixtures;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl6x2World;
use Tests\Support\Pl73Fixtures;
use Tests\Support\Pl8Fixtures;
use Tests\Support\PortalWorld;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-6X.2: one finished upload by the world's Anna, against a request when given. @param array<string, mixed> $w */
function rkUpload(array $w, ?string $request): void
{
    $body = ['name' => 'a.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'] + ($request === null ? [] : ['request' => $request]);
    $up = (string) $w['anna']->post('files/uploads', $body)->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);
    $w['anna']->post("files/uploads/{$up}/complete")->assertOk();
}

/**
 * AH-103 (C1.2) — the EMIT-SITE contract: every live notification type's REAL
 * emitter writes the route keys the shared contract says it must
 * (`packages/api-client/contracts/notification-route-keys.json`), as the exact
 * ULID of the thing the tap should open.
 *
 * Why this exists (the AH-102b §9 rule). Before this file, `thread_ulid` and
 * `campaign_ulid` were asserted by NO test that ran a real emitter, and the push
 * tests built their data by hand — one even used a key (`round`) the emitter never
 * writes (it writes `version`). A test that types its own input proves the typed
 * input. So each case below drives the real path (the assignment listener, the
 * message HTTP routes, the application endpoints, the job-posted fan-out) and
 * reads the PERSISTED row's `data`, never a literal.
 *
 * Types whose contract `bag` is empty need no emitter proof; they are listed in
 * {@see rkNoKeyTypes()} so that a type that GAINS a key must also gain a driver
 * (the meta test below), instead of slipping through un-driven.
 */

/** Types the contract says carry no route key (their destination needs no id). */
function rkNoKeyTypes(): array
{
    return [
        'campaign_application.rejected',
        'creator.approved',
        'creator.rejected',
        'agency_creator_relation.admin_connected',
        'agency_creator_relation.disconnected',
        // PL-7.3 walk C10: these two editing bells open a list screen (My jobs, the pool) and read no id.
        'editing.job_unassigned',
        'editing.pool_grew',
    ];
}

/** Types with a driver below — dataset keys, so no app boot at collection time. */
function rkDriverTypes(): array
{
    return [
        'assignment.invited',
        'assignment.revision_requested',
        'assignment.draft_approved',
        'assignment.draft_rejected',
        'assignment.completed_on_approval',
        'assignment.offer_edited',
        'assignment.not_selected',
        'assignment.manually_verified',
        'assignment.live_verified',
        'assignment.draft_submitted',
        'assignment.contracted',
        'assignment.cancelled',
        'message.received_by_creator',
        'message.received_by_agency',
        'message.relationship_received_by_creator',
        'message.relationship_received_by_agency',
        'campaign_application.accepted',
        'campaign_application.submitted',
        'campaign.job_posted',
        'wave_client_answer.recorded',
        'wave_client_comment.posted',
        'wave_client_answer.card_not_moved',
        'questionnaire.submitted',
        'questionnaire.changed_after_submit',
        'questionnaire_comment.posted',
        'client_team.person_added',
        'client_file.uploaded',
        'file_request.fulfilled',
        'handoff.brief_sent',
        'handoff.brief_updated',
        'handoff.reminder_sent',
        'handoff.footage_creator',
        'handoff.ack_overdue',
        'handoff.agency_alert',
        // PL-7.3 walk C10 (tech-debt 158): the editing bells open the job, its round, its review or the wave's Editing tab.
        'editing.job_assigned',
        'editing.job_claimed',
        'editing.question_posted',
        'editing.answer_posted',
        'editing.script_changed',
        'editing.job_submitted',
        'editing.ad_changes_requested',
        'editing.job_resubmitted',
        'editing.job_approved',
        'editing.comment_replied',
        // PL-8 Stage 1 Part 2: client ad review (agency side).
        'client_ad_batch.submitted',
        'client_ad_batch.card_not_moved',
    ];
}

/**
 * PL-8 Stage 1 Part 2: a batch sent to the brand through the real routes. With `$submit`, the brand decides every ad and submits (the
 * real portal routes), which rings `client_ad_batch.submitted`; without, the card is first moved out of In edits so the send rings
 * `client_ad_batch.card_not_moved`.
 *
 * @return array<string, string>
 */
function rk8ClientAds(bool $submit): array
{
    Mail::fake();
    $w = Pl8Fixtures::approved();
    if (! $submit) {
        $card = BoardCard::query()->withoutGlobalScopes()->where('assignment_id', $w['assignment']->id)->firstOrFail();
        $board = BoardColumn::query()->withoutGlobalScopes()->whereKey($card->column_id)->firstOrFail()->board_id;
        $other = BoardColumn::query()->withoutGlobalScopes()->where('board_id', $board)->where('stage_key', 'approved')->firstOrFail();
        $card->forceFill(['column_id' => $other->id])->save();
    }
    $batch = (string) Pl8Fixtures::send($w)->assertCreated()->json('data.id');
    if ($submit) {
        $z = Pl8Fixtures::client($w);
        Pl8Fixtures::decideAll($z, $batch);
        Pl8Fixtures::submit($z, $batch)->assertOk();
    }

    // PL-8 Session B (2f): the bell now opens the batch's own page, so the batch id is part of the contract.
    return ['batch' => $batch, 'brand_ulid' => $w['brand']->ulid, 'wave_ulid' => $w['wave']->ulid];
}

/**
 * PL-7.3 walk C10: a real job in review (claimed by its editor, every ad uploaded and submitted through the HTTP routes), then the
 * real notifier for the bell under test. Returns the ids every editing row carries.
 *
 * @return array<string, string>
 */
function rk73Editing(Closure $ring): array
{
    Mail::fake();
    $w = Pl73Fixtures::inReview();
    $job = Pl73Fixtures::job($w);
    $ring(app(EditingNotifier::class), $job, $w);

    return ['job_ulid' => $job->ulid, 'wave_ulid' => $w['wave']->ulid, 'brand_ulid' => $w['brand']->ulid];
}

// ── Worlds ───────────────────────────────────────────────────────────────────

/**
 * The assignment-listener world: a real assignment on a real campaign, an agency
 * admin (the inviter, who receives the agency-bound types).
 *
 * @return array{assignment: CampaignAssignment, campaign: Campaign}
 */
function rkListenerWorld(): array
{
    Mail::fake();
    foreach ([
        MissingCreatorMailsEnabled::NAME,
        ApplicationNotificationsEnabled::NAME,
        JobPostedNotificationsEnabled::NAME,
        PostVerifiedMailEnabled::NAME,
    ] as $flag) {
        Feature::activate($flag);
    }

    $fixture = CreatorJobFixture::make();
    $inviter = User::factory()->agencyAdmin($fixture->agency)->createOne();
    $assignment = CampaignAssignment::factory()->status(AssignmentStatus::DraftSubmitted)->createOne([
        'agency_id' => $fixture->agency->id,
        'campaign_id' => $fixture->campaign->id,
        'brand_id' => $fixture->brand->id,
        'creator_id' => $fixture->creator->id,
        'invited_by_user_id' => $inviter->id,
        'contract_id' => Contract::factory()->create()->id,
    ]);

    return ['assignment' => $assignment, 'campaign' => $fixture->campaign];
}

function rkFire(CampaignAssignment $assignment, AuditAction $action): void
{
    event(new AssignmentTransitioned(
        assignment: $assignment,
        from: AssignmentStatus::Producing,
        to: AssignmentStatus::DraftSubmitted,
        action: $action,
        triggeredByUserId: null,
    ));
}

/**
 * The campaign-assignment message world (creator + agency admin + manager).
 *
 * @return array{agency: Agency, campaign: Campaign, assignment: CampaignAssignment, creatorUser: User, admin: User}
 */
function rkMessageWorld(): array
{
    $agency = Agency::factory()->createOne();
    $brand = Brand::factory()->forAgency($agency->id)->createOne();
    $campaign = Campaign::factory()->createOne(['agency_id' => $agency->id, 'brand_id' => $brand->id]);
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    User::factory()->agencyManager($agency)->createOne();

    $creatorUser = User::factory()->createOne();
    $creator = CreatorFactory::new()->createOne(['user_id' => $creatorUser->id]);

    $assignment = CampaignAssignment::factory()->status(AssignmentStatus::Contracted)->createOne([
        'agency_id' => $agency->id,
        'campaign_id' => $campaign->id,
        'brand_id' => $brand->id,
        'creator_id' => $creator->id,
        'invited_by_user_id' => $admin->id,
    ]);

    return compact('agency', 'campaign', 'assignment', 'creatorUser', 'admin');
}

/**
 * The relationship-thread world: a rostered, approved creator of an agency.
 *
 * @return array{agency: Agency, creatorUser: User, admin: User, creatorUlid: string}
 */
function rkRelationshipWorld(): array
{
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $creatorUser = User::factory()->createOne();
    $creator = CreatorFactory::new()->approved()->createOne(['user_id' => $creatorUser->id]);

    AgencyCreatorRelation::factory()->createOne([
        'agency_id' => $agency->id,
        'creator_id' => $creator->id,
        'relationship_status' => RelationshipStatus::Roster,
        'is_blacklisted' => false,
    ]);

    return ['agency' => $agency, 'creatorUser' => $creatorUser, 'admin' => $admin, 'creatorUlid' => $creator->ulid];
}

function rkThreadUlid(): string
{
    return RelationshipThread::withoutGlobalScopes()->firstOrFail()->ulid;
}

// ── Drivers: each returns the key => value pairs the persisted row must carry ──

/**
 * @return array<string, Closure(mixed): array<string, string>>
 */
function rkDrivers(): array
{
    $listenerCreator = static fn (AuditAction $action): Closure => static function (mixed $t) use ($action): array {
        $w = rkListenerWorld();
        rkFire($w['assignment'], $action);

        return ['assignment_ulid' => $w['assignment']->ulid];
    };

    $listenerAgency = static fn (AuditAction $action): Closure => static function (mixed $t) use ($action): array {
        $w = rkListenerWorld();
        rkFire($w['assignment'], $action);

        return ['campaign_ulid' => $w['campaign']->ulid];
    };

    return [
        'assignment.invited' => $listenerCreator(AuditAction::AssignmentInvited),
        'assignment.revision_requested' => $listenerCreator(AuditAction::AssignmentRevisionRequested),
        'assignment.draft_approved' => $listenerCreator(AuditAction::AssignmentDraftApproved),
        'assignment.draft_rejected' => $listenerCreator(AuditAction::AssignmentDraftRejected),
        'assignment.completed_on_approval' => $listenerCreator(AuditAction::AssignmentCompletedOnApproval),
        'assignment.manually_verified' => $listenerCreator(AuditAction::AssignmentManuallyVerified),
        'assignment.live_verified' => $listenerCreator(AuditAction::AssignmentLiveVerified),
        'assignment.draft_submitted' => $listenerAgency(AuditAction::AssignmentDraftSubmitted),
        'assignment.contracted' => $listenerAgency(AuditAction::AssignmentContracted),

        // AH-104b-del: the erased-creator cancellation (the system's fixed reason, no acting user).
        'assignment.cancelled' => static function (mixed $t): array {
            $w = rkListenerWorld();
            $w['assignment']->forceFill([
                'cancelled_reason' => CampaignAssignment::CANCELLED_REASON_CREATOR_ERASED,
                'cancelled_by_user_id' => null,
            ])->save();
            rkFire($w['assignment'], AuditAction::AssignmentCancelled);

            return ['campaign_ulid' => $w['campaign']->ulid];
        },

        // The real offer-edit endpoint (AH-118).
        'assignment.offer_edited' => function (mixed $t): array {
            Mail::fake();
            Feature::activate(AssignmentOfferEditEnabled::NAME);
            $s = rkMessageWorld();
            $s['assignment']->forceFill([
                'status' => AssignmentStatus::Invited,
                'agreed_fee_minor_units' => 100_00,
                'agreed_fee_currency' => 'EUR',
            ])->save();

            $t->actingAs($s['admin'])
                ->patchJson("/api/v1/agencies/{$s['agency']->ulid}/campaigns/{$s['campaign']->ulid}/assignments/{$s['assignment']->ulid}/offer", ['agreed_fee_minor_units' => 250_00])
                ->assertOk();

            return ['assignment_ulid' => $s['assignment']->ulid];
        },

        // PL-6.1: the real "not selected" route of a wave (all five flags on).
        'assignment.not_selected' => function (mixed $t): array {
            Mail::fake();
            Pl61Fixtures::allFlags();
            $w = CreatorFixtures::world();
            $creator = CreatorFixtures::invitee($w['campaign']);
            $slot = CreatorFixtures::slot($w, $creator);
            $t->actingAs($w['admin'])->postJson(CreatorFixtures::url($w, "{$slot->ulid}/not-selected"), [])->assertOk();

            return ['assignment_ulid' => CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $creator->id)->value('ulid')];
        },

        // The real HTTP routes — the same ones MessageNotificationTest drives.
        'message.received_by_creator' => function (mixed $t): array {
            $s = rkMessageWorld();
            $t->actingAs($s['admin'])
                ->postJson("/api/v1/agencies/{$s['agency']->ulid}/campaigns/{$s['campaign']->ulid}/assignments/{$s['assignment']->ulid}/messages", ['body' => 'welcome aboard'])
                ->assertCreated();

            return ['assignment_ulid' => $s['assignment']->ulid];
        },
        'message.received_by_agency' => function (mixed $t): array {
            $s = rkMessageWorld();
            $t->actingAs($s['creatorUser'])
                ->postJson("/api/v1/creators/me/assignments/{$s['assignment']->ulid}/messages", ['body' => 'hello agency'])
                ->assertCreated();

            return ['campaign_ulid' => $s['campaign']->ulid];
        },

        // The real relationship-message routes — RelationshipMessageApiTest's.
        'message.relationship_received_by_creator' => function (mixed $t): array {
            $s = rkRelationshipWorld();
            $t->actingAs($s['admin'])
                ->postJson("/api/v1/agencies/{$s['agency']->ulid}/creators/{$s['creatorUlid']}/relationship-messages", ['body' => 'ping'])
                ->assertCreated();

            return ['thread_ulid' => rkThreadUlid()];
        },
        'message.relationship_received_by_agency' => function (mixed $t): array {
            $s = rkRelationshipWorld();
            $t->actingAs($s['creatorUser'])
                ->postJson("/api/v1/creators/me/relationship-threads/{$s['agency']->ulid}/messages", ['body' => 'ping'])
                ->assertCreated();

            return ['thread_ulid' => rkThreadUlid()];
        },

        // The real apply endpoint.
        'campaign_application.submitted' => function (mixed $t): array {
            Mail::fake();
            Feature::activate(ApplicationNotificationsEnabled::NAME);
            $fixture = CreatorJobFixture::make();
            User::factory()->agencyAdmin($fixture->agency)->createOne();

            $t->actingAs($fixture->user)->postJson($fixture->applyUrl())->assertCreated();

            return ['campaign_ulid' => $fixture->campaign->ulid];
        },

        // The real accept endpoint: the assignment ULID is the one the accept just created.
        'campaign_application.accepted' => function (mixed $t): array {
            Mail::fake();
            Feature::activate(ApplicationNotificationsEnabled::NAME);
            $fixture = CreatorJobFixture::make();
            $admin = User::factory()->agencyAdmin($fixture->agency)->createOne();
            $application = CampaignApplication::factory()->createOne([
                'campaign_id' => $fixture->campaign->id,
                'agency_id' => $fixture->agency->id,
                'creator_id' => $fixture->creator->id,
            ]);

            $t->actingAs($admin)
                ->postJson(
                    "/api/v1/agencies/{$fixture->agency->ulid}/campaigns/{$fixture->campaign->ulid}/applications/{$application->ulid}/accept",
                    ['agreed_fee_minor_units' => 500_000, 'agreed_fee_currency' => 'EUR'],
                )
                ->assertSuccessful();

            return ['assignment_ulid' => CampaignAssignment::withoutGlobalScopes()->where('campaign_id', $fixture->campaign->id)->firstOrFail()->ulid];
        },

        // PL-5.1 S10: the real portal answer and comment routes, as a client person; the agency (the wave's creator) is told.
        'wave_client_answer.recorded' => function (mixed $t): array {
            $w = PortalWorld::build();
            $wv = $w['wave']->ulid;
            $c = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk()->json('data.0');
            $copy = (int) DB::table('wave_concept_versions')->join('wave_concepts as c', 'c.id', '=', 'wave_concept_versions.concept_id')->where('c.ulid', $c['id'])->max('wave_concept_versions.number');
            $w['anna']->post("waves/{$wv}/markets/{$w['sk']}/concepts/{$c['id']}/answer", ['status' => 'changes_requested', 'copy' => $copy, 'reason' => 'Shorter', 'request_id' => (string) Str::uuid()])->assertOk();

            return ['brand_ulid' => $w['brand']->ulid, 'wave_ulid' => $wv];
        },
        'wave_client_comment.posted' => function (mixed $t): array {
            $w = PortalWorld::build();
            $wv = $w['wave']->ulid;
            $c = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk()->json('data.0');
            $w['anna']->post("waves/{$wv}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => 'Hook?', 'request_id' => (string) Str::uuid()])->assertCreated();

            return ['brand_ulid' => $w['brand']->ulid, 'wave_ulid' => $wv];
        },
        'wave_client_answer.card_not_moved' => function (mixed $t): array {
            $w = PortalWorld::build();
            $answer = (new WaveClientAnswer)->forceFill(['by_kind' => 'client', 'subject_kind' => 'creator', 'market_id' => $w['skId']]);
            app(ClientActivityNotifier::class)->cardNotMoved($answer, $w['wave'], 'beyond_selected');

            return ['brand_ulid' => $w['brand']->ulid, 'wave_ulid' => $w['wave']->ulid];
        },

        // PL-6X.1: the real submit, and the real change after it, as a client person; the agency's admins and managers are told.
        'questionnaire.submitted' => function (mixed $t): array {
            $w = QuestionnaireWorld::build();
            QuestionnaireWorld::fillRequired($w, $w['anna']);
            $w['anna']->post('questionnaire/submit')->assertOk();

            return ['brand_ulid' => $w['brand']->ulid];
        },
        'questionnaire.changed_after_submit' => function (mixed $t): array {
            $w = QuestionnaireWorld::build();
            QuestionnaireWorld::fillRequired($w, $w['anna']);
            $w['anna']->post('questionnaire/submit')->assertOk();
            Carbon::setTestNow(Carbon::now()->addMinutes(31));
            QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'A change'], 1)->assertOk();

            return ['brand_ulid' => $w['brand']->ulid];
        },
        'questionnaire_comment.posted' => function (mixed $t): array {
            $w = QuestionnaireWorld::build();
            $w['anna']->post('questionnaire/questions/pain_point/comments', ['body' => 'A comment', 'request_id' => (string) Str::uuid()])->assertOk();

            return ['brand_ulid' => $w['brand']->ulid];
        },

        // PL-6X.2: the real invitation by a client person, the real upload, and the real upload that answers a real request.
        'client_team.person_added' => function (mixed $t): array {
            $w = Pl6x2World::build();
            $w['anna']->post('team/invitations', ['name' => 'Nina Newcomer', 'email' => 'newcomer@client.example.test'])->assertStatus(201);

            return ['brand_ulid' => $w['brand']->ulid];
        },
        'client_file.uploaded' => function (mixed $t): array {
            $w = Pl6x2World::build();
            rkUpload($w, null);

            return ['brand_ulid' => $w['brand']->ulid];
        },
        'file_request.fulfilled' => function (mixed $t): array {
            $w = Pl6x2World::build();
            $id = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Logo'])->assertStatus(201)->json('data.id');
            rkUpload($w, $id);

            return ['brand_ulid' => $w['brand']->ulid];
        },

        // PL-6.2 S8: the real send, the real change of dates, the real sweeper, and the creator's real decline.
        'handoff.brief_sent' => function (mixed $t): array {
            $w = rk62Sent();

            return ['assignment_ulid' => $w['assignment']->ulid];
        },
        'handoff.brief_updated' => function (mixed $t): array {
            $w = rk62Sent();
            $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
            Pl62Fixtures::as($w['admin'])->patchJson(Pl62Fixtures::url($w, $w['slot'], '/dates'), ['upload_due_on' => CarbonImmutable::parse($brief->upload_due_on->toDateString())->addDays(3)->toDateString()])->assertOk();

            return ['assignment_ulid' => $w['assignment']->ulid];
        },
        'handoff.reminder_sent' => function (mixed $t): array {
            $w = rk62Sent();
            $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
            rk62Sweep(CarbonImmutable::parse($brief->ack_due_on->toDateString().' 09:00:00', 'UTC')->subDay());

            return ['assignment_ulid' => $w['assignment']->ulid];
        },
        'handoff.footage_creator' => function (mixed $t): array {
            $w = rk62Sent();
            $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
            app(HandoffNotifier::class)->footageToCreator($brief, 'refilm');

            return ['assignment_ulid' => $w['assignment']->ulid];
        },
        'handoff.ack_overdue' => function (mixed $t): array {
            $w = rk62Sent();
            $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
            rk62Sweep(CarbonImmutable::parse($brief->ack_due_on->toDateString().' 09:00:00', 'UTC')->addDay());

            return ['assignment_ulid' => $w['assignment']->ulid];
        },
        'handoff.agency_alert' => function (mixed $t): array {
            $w = rk62Sent();
            Pl62Fixtures::as($w['creator']->user()->firstOrFail())->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'Not free.'])->assertOk();

            return ['brand_ulid' => $w['brand']->ulid, 'wave_ulid' => $w['wave']->ulid];
        },

        'editing.job_assigned' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->assigned($j->id, (int) $j->editor_user_id, $w['admin']->id)),
        'editing.job_claimed' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->claimed($j->id, (int) $j->editor_user_id)),
        'editing.question_posted' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->messagePosted($j->id, (int) $j->editor_user_id, true)),
        'editing.answer_posted' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->messagePosted($j->id, $w['admin']->id, false)),
        'editing.script_changed' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->scriptChanged($j->id)),
        'editing.job_submitted' => fn (mixed $t): array => rk73Editing(static fn () => null),   // the world's own submit rang it
        'editing.ad_changes_requested' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => Pl73Fixtures::changes($w, $w['ads'][0], $w['versions'][0])->assertOk()),
        'editing.job_resubmitted' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->resubmitted($j->id, (int) $j->editor_user_id)),
        'editing.job_approved' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => Pl73Fixtures::approveAll($w)),
        'editing.comment_replied' => fn (mixed $t): array => rk73Editing(static fn (EditingNotifier $n, EditingJob $j, array $w) => $n->replyPosted($j->id, $w['admin']->id, false, null)),
        'client_ad_batch.submitted' => fn (mixed $t): array => rk8ClientAds(true),
        'client_ad_batch.card_not_moved' => fn (mixed $t): array => rk8ClientAds(false),

        'campaign.job_posted' => function (mixed $t): array {
            Mail::fake();
            Feature::activate(JobPostedNotificationsEnabled::NAME);
            $fixture = CreatorJobFixture::make();

            app(JobPostedFanOutService::class)->send($fixture->campaign);

            return ['campaign_ulid' => $fixture->campaign->ulid];
        },
    ];
}

/** PL-6.2: a wave world whose one creator has been SENT the brief (real HTTP send). */
function rk62Sent(): array
{
    Mail::fake();
    $w = Pl62Fixtures::ready();
    Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot']), [])->assertCreated();

    return $w;
}

function rk62Sweep(CarbonImmutable $now): void
{
    Pl62Fixtures::allFlags();
    Artisan::call('handoff:sweep', ['--now' => $now->toIso8601String()]);
}

// ── The contract ─────────────────────────────────────────────────────────────

it('every contract type is either driven here or declared key-less (a new key forces a driver)', function (): void {
    $contract = array_keys(NotificationRouteKeys::types());
    $covered = [...rkDriverTypes(), ...rkNoKeyTypes()];

    sort($contract);
    sort($covered);

    $driven = array_keys(rkDrivers());
    $declared = rkDriverTypes();
    sort($driven);
    sort($declared);

    expect($covered)->toBe($contract)
        ->and($driven)->toBe($declared);

    foreach (rkNoKeyTypes() as $type) {
        expect(NotificationRouteKeys::bagKeys($type))->toBe([], "{$type} is declared key-less but the contract gives it keys");
    }
    foreach (rkDriverTypes() as $type) {
        expect(NotificationRouteKeys::bagKeys($type))->not->toBe([], "{$type} has a driver but the contract needs no key");
    }
});

it('the REAL emitter writes the contract keys, with the exact ULID of the thing to open', function (string $type): void {
    $expected = rkDrivers()[$type]($this);

    $rows = Notification::query()->where('type', $type)->get();
    expect($rows->count())->toBeGreaterThan(0, "{$type}: the real emit path wrote no row");

    foreach ($rows as $row) {
        $data = $row->data ?? [];

        foreach (NotificationRouteKeys::bagKeys($type) as $key) {
            expect($data[$key] ?? null)->toBe($expected[$key] ?? '(driver gave no expectation)', "{$type}: data.{$key}");
            expect(preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', (string) ($data[$key] ?? '')))->toBe(1, "{$type}: data.{$key} is not ULID-shaped");
        }
    }
})->with(rkDriverTypes());

it('the creator leg of a campaign message keeps its bag exactly as before (no campaign_ulid leaks into creator rows)', function (): void {
    $s = rkMessageWorld();
    $this->actingAs($s['admin'])
        ->postJson("/api/v1/agencies/{$s['agency']->ulid}/campaigns/{$s['campaign']->ulid}/assignments/{$s['assignment']->ulid}/messages", ['body' => 'welcome aboard'])
        ->assertCreated();

    $row = Notification::query()->where('type', NotificationType::MessageReceivedByCreator->value)->firstOrFail();
    $keys = array_keys($row->data ?? []);
    sort($keys);

    expect($keys)->toBe(['assignment_ulid', 'campaign_name', 'sender_name']);
});
