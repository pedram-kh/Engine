<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Models\CampaignJobNotification;
use App\Modules\Creators\Enums\SocialPlatform;
use App\Modules\Creators\Models\Creator;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Creators\Models\CreatorKycVerification;
use App\Modules\Creators\Models\CreatorPayoutMethod;
use App\Modules\Creators\Models\CreatorPortfolioItem;
use App\Modules\Creators\Models\CreatorSocialAccount;
use App\Modules\Creators\Models\CreatorTaxProfile;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Models\MessageEmailDebounce;
use App\Modules\Messaging\Models\MessageReadReceipt;
use App\Modules\Messaging\Models\MessageThread;
use App\Modules\Messaging\Models\RelationshipMessage;
use App\Modules\Messaging\Models\RelationshipMessageReadReceipt;
use App\Modules\Messaging\Models\RelationshipThread;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\PushDelivery;
use App\Modules\Notifications\Models\UserPushToken;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveStrategyNote;
use App\Modules\TalentPools\Models\TalentPoolMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A seeded graph for the erasure specs: one creator ("subject") and everything
 * the PII map says erasure reaches, built with SYMMETRIC bystanders.
 *
 * `seedSubject()` is called once per creator with identical shape, so every
 * selection should count exactly the same number of rows for each. A selection
 * that leaks across creators doubles its count; one that misses halves it. That
 * is a sharper negative than a hand-written "this other row is not touched".
 *
 * The agency member who sent or received rows about the creator is shared
 * context, created per call because each subject lives in its own agency.
 */
final class ErasureGraph
{
    public function __construct(
        public readonly User $user,
        public readonly Creator $creator,
        public readonly string $email,
        public readonly string $kycSessionId,
        public readonly User $agencyMember,
        /** @var array{delete: list<string>, keep: list<string>} object keys the file stage must delete / must leave */
        public readonly array $files = ['delete' => [], 'keep' => []],
    ) {}

    /** Put one small object on the (faked) media disk for every key of the graph. */
    public function putFiles(): void
    {
        foreach ([...$this->files['delete'], ...$this->files['keep']] as $key) {
            Storage::disk('media')->put($key, 'bytes of '.$key);
        }
    }

    /**
     * Rows the shape below creates for ONE subject, per selection id. A zero is
     * deliberate (a row that exists but must NOT be selected: already erased,
     * or not the subject's).
     *
     * @return array<string, int>
     */
    public static function expectedCounts(): array
    {
        $counts = [
            'users' => 1,
            'creators' => 1,
            'sessions' => 2,
            'personal_access_tokens' => 2,
            'password_reset_tokens' => 1,
            'user_push_tokens' => 2,
            'push_deliveries' => 2,
            'user_notification_preferences' => 2,
            'features' => 1,
            'failed_jobs' => 2,
            'creator_tax_profiles' => 1,
            'creator_payout_methods' => 1,
            'creator_kyc_verifications' => 1,
            'creator_social_accounts' => 2,
            'creator_portfolio_items' => 2,
            'creator_availability_blocks' => 2,
            'talent_pool_creators' => 1,
            'campaign_job_notifications' => 1,
            'message_read_receipts' => 1,
            'relationship_message_read_receipts' => 1,
            'message_email_debounces' => 1,
            'agency_creator_relations.invitation' => 1,
            'campaign_applications.note' => 1,
            // PL-3.1 (Q6): the subject's decision rows that hold a note or comment; the already-scrubbed twin is not counted.
            // PL-6.1: the subject's "not selected" note; its already-scrubbed twin (no note) is not counted.
            'assignment_not_selected_notices.note' => 1,
            // PL-6.2: the subject's brief holding the reason they gave when declining.
            'handoff_briefs.decline_reason' => 1,
            // PL-6.3: the subject's footage keeps its objects; only the words she wrote (what she said, her file name) are scrubbed.
            'footage_slots.said_text' => 1,
            'footage_clips.file_name' => 1,
            'footage_clips.kept_refilm' => 1,
            // PL-6X.1: the subject's extra file holds her file name and a note (scrubbed); a twin with neither is not counted.
            'footage_extras.words' => 1,
            // PL-7.2: the ad version of the subject's editing job that holds a file name; its twin without one is not counted.
            'editing_ad_versions.file_name' => 1,
            'wave_creator_decisions.free_text' => 1,
            // PL-3.3: the subject's script decision holding a note and a comment, and a script note; their already-scrubbed twins are not counted.
            'wave_script_decisions.free_text' => 1,
            'wave_strategy_notes.script_body' => 1,
            // PL-5.1 S12: the subject's two comments with text, and the one on-behalf answer holding typed text.
            'wave_client_comments.creator_text' => 2,
            'wave_client_answers.behalf_text' => 1,
            // PL-9.2: an AI draft of a new script for the subject's place, and one of a translation of their script; the concept draft beside them is nobody's.
            'ai_drafts.scripts' => 2,
            // The graph's open assignment; its terminal twin (seeded below) is deliberately not counted.
            'campaign_assignments.cancel' => 1,
            'messages.attachments' => 1,
            // AH-119 B4: the subject's kept originals and deleted text (one of each per table); the agency member's own are left.
            'messages.original_body' => 1,
            'messages.deleted_body' => 1,
            'relationship_messages.attachments' => 1,
            'relationship_messages.original_body' => 1,
            'relationship_messages.deleted_body' => 1,
            'notifications.own_feed' => 2,
            'notifications.actor' => 1,
            'notifications.subject' => 2,
            'tracked_jobs.failures' => 1,
            'integration_events.payload' => 1,
            'audit_logs.S1' => 2,
            'audit_logs.S2' => 1,
            'audit_logs.S3' => 1,
            // S4 = the payout method's created row, the one S4 row holding a key to scrub (`provider_account_id`);
            // the tax profile's and the two relations' rows hold nothing to scrub and are not counted.
            'audit_logs.S4' => 1,
            'audit_logs.S5' => 1,
            // S1 2 + S2 1 + S3 1 + S4 1 + S5 1, and no row matches two predicates.
            'audit_logs.union' => 6,
        ];
        ksort($counts);

        return $counts;
    }

    public static function seedSubject(string $tag): self
    {
        $email = "subject-{$tag}@example.test";
        $user = User::factory()->creator()->createOne(['email' => $email, 'name' => "Subject {$tag}"]);
        $creator = Creator::factory()->createOne(['user_id' => $user->id, 'display_name' => "Display {$tag}", 'phone' => '+39 333 000 '.str_pad((string) (crc32($tag) % 10000), 4, '0', STR_PAD_LEFT)]);
        $agencyMember = User::factory()->agencyAdmin()->createOne();

        $campaign = Campaign::factory()->createOne();
        $kycSessionId = "kyc-session-{$tag}-".bin2hex(random_bytes(4));

        // 4a — identity and tokens.
        $tokens = [$user->createToken('phone'), $user->createToken('tablet')];
        for ($i = 0; $i < 2; $i++) {
            DB::table('sessions')->insert(['id' => "sess-{$tag}-{$i}", 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'phpunit', 'payload' => 'x', 'last_activity' => time()]);
        }
        DB::table('password_reset_tokens')->insert(['email' => strtoupper($email), 'token' => 'hashed', 'created_at' => now()]);
        foreach ($tokens as $token) {
            UserPushToken::factory()->createOne(['user_id' => $user->id, 'personal_access_token_id' => $token->accessToken->id]);
        }
        PushDelivery::factory()->count(2)->create(['user_id' => $user->id]);
        NotificationPreference::factory()->createOne(['user_id' => $user->id, 'channel' => 'in_app']);
        NotificationPreference::factory()->createOne(['user_id' => $user->id, 'channel' => 'push']);
        DB::table('features')->insert(['name' => 'some-flag', 'scope' => $user->getMorphClass().'|'.$user->id, 'value' => 'true', 'created_at' => now(), 'updated_at' => now()]);
        self::failedJob("payload carries {$email} in a queued mail", 'ok');
        self::failedJob('ok', "Exception: could not deliver to {$email}.");
        self::failedJob("payload for not{$email} (a different person)", 'ok');

        // 4b — satellites.
        CreatorTaxProfile::factory()->createOne(['creator_id' => $creator->id]);
        CreatorPayoutMethod::factory()->createOne(['creator_id' => $creator->id, 'provider' => 'mock']);
        CreatorKycVerification::factory()->createOne(['creator_id' => $creator->id, 'provider_session_id' => $kycSessionId]);
        CreatorSocialAccount::factory()->createOne(['creator_id' => $creator->id, 'platform' => SocialPlatform::Instagram]);
        CreatorSocialAccount::factory()->createOne(['creator_id' => $creator->id, 'platform' => SocialPlatform::TikTok])->delete();
        $own = "creators/{$creator->ulid}";
        CreatorPortfolioItem::factory()->createOne(['creator_id' => $creator->id, 's3_path' => "{$own}/portfolio/{$tag}-1.jpg", 'thumbnail_path' => "{$own}/portfolio/thumbs/{$tag}-1.jpg"]);
        CreatorPortfolioItem::factory()->createOne(['creator_id' => $creator->id, 's3_path' => "{$own}/portfolio/{$tag}-2.jpg", 'thumbnail_path' => null])->delete();
        DB::table('creators')->where('id', $creator->id)->update(['avatar_path' => "{$own}/avatar/{$tag}-current.jpg", 'cover_path' => "{$own}/cover-{$tag}.jpg"]);
        CreatorAvailabilityBlock::factory()->count(2)->create(['creator_id' => $creator->id]);
        TalentPoolMembership::factory()->createOne(['creator_id' => $creator->id]);
        CampaignJobNotification::factory()->createOne(['creator_id' => $creator->id]);

        $assignment = CampaignAssignment::factory()->createOne(['campaign_id' => $campaign->id, 'creator_id' => $creator->id]);
        // A finished one: the rider must leave it as it is (a leak or a miss shows as a count that is not 1).
        CampaignAssignment::factory()->createOne(['campaign_id' => Campaign::factory()->createOne()->id, 'creator_id' => $creator->id, 'status' => AssignmentStatus::Declined]);
        $thread = MessageThread::factory()->createOne(['assignment_id' => $assignment->id]);
        $ownMessage = Message::factory()->fromCreator()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $user->id]);
        MessageReadReceipt::factory()->createOne(['message_id' => $ownMessage->id, 'user_id' => $user->id]);
        MessageEmailDebounce::factory()->createOne(['thread_id' => $thread->id, 'recipient_user_id' => $user->id]);

        $relationshipThread = RelationshipThread::factory()->createOne(['creator_id' => $creator->id]);
        $ownRelationshipMessage = RelationshipMessage::factory()->fromCreator()->createOne(['thread_id' => $relationshipThread->id, 'sender_user_id' => $user->id]);
        RelationshipMessageReadReceipt::factory()->createOne(['message_id' => $ownRelationshipMessage->id, 'user_id' => $user->id]);

        // 4c — rows an agency holds.
        $relation = AgencyCreatorRelation::factory()->prospect("token-{$tag}")->createOne(['creator_id' => $creator->id]);
        AgencyCreatorRelation::factory()->pendingRequest()->createOne(['creator_id' => $creator->id]);
        CampaignApplication::factory()->withNote("pitch {$tag}")->createOne(['creator_id' => $creator->id, 'campaign_id' => $campaign->id]);
        CampaignApplication::factory()->createOne(['creator_id' => $creator->id]);
        // PL-3.1 (Q6): a wave slot for the subject with one decision holding a comment, and an already-scrubbed one.
        $slot = WaveCreator::factory()->createOne(['creator_id' => $creator->id]);
        WaveCreatorDecision::factory()->createOne(['wave_creator_id' => $slot->id, 'status' => CreatorDecisionStatus::SuggestAnother, 'comment' => "swap {$tag}"]);
        WaveCreatorDecision::factory()->createOne(['wave_creator_id' => $slot->id, 'status' => CreatorDecisionStatus::Approved]);
        // PL-6.1: a "not selected" notice with a note, and one without (nothing to scrub).
        foreach (["note {$tag}", null] as $note) {
            DB::table('assignment_not_selected_notices')->insert([
                'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'wave_id' => $slot->wave_id, 'assignment_id' => $assignment->id,
                'creator_id' => $creator->id, 'note' => $note, 'created_by_user_id' => $agencyMember->id, 'created_at' => now(),
            ]);
        }
        // PL-6.2: the subject's brief, declined with a reason (the reason is scrubbed).
        $plBriefId = DB::table('handoff_briefs')->insertGetId([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'wave_id' => $slot->wave_id, 'wave_creator_id' => $slot->id,
            'assignment_id' => $assignment->id, 'creator_id' => $creator->id, 'current_version' => 1, 'sent_at' => now(), 'declined_at' => now(),
            'decline_reason' => "cannot film {$tag}", 'ack_due_on' => '2027-01-05', 'film_due_on' => '2027-01-10', 'upload_due_on' => '2027-01-12',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // PL-3.3: a script of that slot, one version, a decision with a comment, one already scrubbed, and notes on it (one erased).
        $script = WaveScript::factory()->createOne(['wave_creator_id' => $slot->id]);
        // PL-6.3: the subject's footage: one slot holding what she said and a re-film note the agency wrote, one clip with her file name.
        $plSub = DB::table('footage_submissions')->insertGetId([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'wave_id' => $slot->wave_id, 'brief_id' => $plBriefId,
            'assignment_id' => $assignment->id, 'creator_id' => $creator->id, 'state' => 'in_progress', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $plFootageSlot = DB::table('footage_slots')->insertGetId([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'submission_id' => $plSub, 'script_id' => $script->id, 'kind' => 'hook',
            'ref' => 'hook', 'spec_hash' => str_repeat('a', 40), 'state' => 'uploaded', 'said_text' => "what I said {$tag}", 'refilm_note' => "agency note {$tag}",
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('footage_clips')->insert([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'slot_id' => $plFootageSlot, 'status' => 'uploaded', 'object_key' => "footage-{$tag}",
            'part_size' => 16777216, 'declared_bytes' => 1000, 'actual_bytes' => 1000, 'container' => 'mp4', 'original_filename' => "my {$tag} holiday.mp4",
            'file_last_modified' => 1700000000000, 'started_at' => now(), 'last_activity_at' => now(), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Staging walk C9: the earlier clip kept under a re-filmed one, its file name already gone (so only the kept-clip step counts it).
        DB::table('footage_clips')->insert([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'slot_id' => $plFootageSlot, 'status' => 'superseded', 'object_key' => "footage-{$tag}-earlier",
            'part_size' => 16777216, 'declared_bytes' => 1000, 'actual_bytes' => 1000, 'container' => 'mp4', 'original_filename' => null, 'refilm_note' => "agency note {$tag}", 'refilm_asked_at' => now(),
            'started_at' => now(), 'last_activity_at' => now(), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([["extra {$tag}.jpg", "note {$tag}"], [null, null]] as $i => [$extraName, $extraNote]) {
            DB::table('footage_extras')->insert([
                'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'submission_id' => $plSub, 'script_id' => $script->id, 'status' => 'ready', 'kind' => 'photo', 'container' => 'jpg',
                'original_filename' => $extraName, 'note' => $extraNote, 'object_key' => "extra-{$tag}-{$i}", 'part_size' => 16777216, 'declared_bytes' => 1000, 'actual_bytes' => 1000,
                'started_at' => now(), 'last_activity_at' => now(), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $version = WaveScriptVersion::factory()->createOne(['script_id' => $script->id]);
        // PL-7.2: the subject's editing job with one ad and two versions: one holding the file name the editor's machine gave it (scrubbed),
        // one already without (not counted).
        $plJob = DB::table('editing_jobs')->insertGetId([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'wave_id' => $slot->wave_id, 'brief_id' => $plBriefId, 'script_id' => $script->id,
            'script_version_id' => $version->id, 'creator_id' => $creator->id, 'state' => 'editing', 'revision' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $plAd = DB::table('editing_ads')->insertGetId([
            'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'job_id' => $plJob, 'hook_key' => 'hook', 'position' => 1, 'spec_hash' => str_repeat('b', 40),
            'state' => 'uploaded', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([["{$tag} ad v1.mp4", now()], [null, null]] as $i => [$adName, $adModified]) {
            DB::table('editing_ad_versions')->insert([
                'ulid' => (string) Str::ulid(), 'agency_id' => $assignment->agency_id, 'job_id' => $plJob, 'ad_id' => $plAd, 'number' => $i + 1, 'status' => 'uploaded',
                'object_key' => "ad-{$tag}-{$i}", 'part_size' => 16777216, 'declared_bytes' => 1000, 'actual_bytes' => 1000, 'container' => 'mp4',
                'original_filename' => $adName, 'file_last_modified' => $adModified, 'started_at' => now(), 'last_activity_at' => now(), 'completed_at' => now(),
                'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        WaveScriptDecision::factory()->createOne(['version_id' => $version->id, 'status' => 'changes_requested', 'comment' => "redo {$tag}"]);
        WaveScriptDecision::factory()->createOne(['version_id' => $version->id, 'status' => 'approved']);
        WaveStrategyNote::factory()->createOne(['wave_id' => $script->wave_id, 'step' => 'scripts', 'market_id' => $script->market_id, 'script_id' => $script->id, 'body' => "about the script {$tag}"]);
        WaveStrategyNote::factory()->createOne(['wave_id' => $script->wave_id, 'step' => 'scripts', 'market_id' => $script->market_id, 'script_id' => $script->id, 'body' => '[erased]']);
        // PL-5.1 S12: two client-portal comments about the subject's slot and script (text kept until the scrub), their text-less twin (not
        // counted), and an on-behalf answer holding typed text about the script (its already-scrubbed twin is not counted).
        $plBrand = DB::table('waves')->where('id', $script->wave_id)->value('brand_id');
        $plBlank = ['market_id' => null, 'section_key' => null, 'concept_id' => null, 'wave_creator_id' => null, 'script_id' => null, 'deleted_at' => null, 'body' => null];
        $plThread = $plBlank + ['agency_id' => $script->agency_id, 'brand_id' => $plBrand, 'wave_id' => $script->wave_id, 'author_kind' => 'client', 'created_at' => now(), 'updated_at' => now()];
        foreach ([
            ['anchor_kind' => 'creator', 'wave_creator_id' => $slot->id, 'body' => "about the creator {$tag}"],
            ['anchor_kind' => 'script', 'script_id' => $script->id, 'body' => "about the script line {$tag}"],
            ['anchor_kind' => 'script', 'script_id' => $script->id, 'deleted_at' => now()],
        ] as $row) {
            DB::table('wave_client_comments')->insert(['ulid' => (string) Str::ulid()] + $row + $plThread);
        }
        $plAnswer = array_merge($plBlank, ['market_id' => null, 'agency_id' => $script->agency_id, 'brand_id' => $plBrand, 'wave_id' => $script->wave_id, 'subject_kind' => 'script', 'script_id' => $script->id, 'script_version_id' => $version->id, 'status' => 'approved', 'by_kind' => 'agency_on_behalf', 'answered_at' => now(), 'created_at' => now()]);
        unset($plAnswer['deleted_at'], $plAnswer['body']);
        foreach ([["phone call {$tag}", "Mr {$tag}"], ['[erased]', null]] as [$reason, $who]) {
            DB::table('wave_client_answers')->insert(['ulid' => (string) Str::ulid(), 'behalf_reason' => $reason, 'behalf_client_name' => $who] + $plAnswer);
        }
        // PL-9.2: what the AI proposed for the subject's place and script, and a concept draft of the same run that is nobody's.
        $plRun = DB::table('ai_runs')->insertGetId([
            'ulid' => (string) Str::ulid(), 'agency_id' => $script->agency_id, 'brand_id' => $plBrand, 'wave_id' => $script->wave_id, 'kind' => 'scripts', 'state' => 'done', 'asked_at' => now(),
            'provider' => 'fake', 'model' => 'sample-texts', 'instructions_version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $plPersona = WavePersona::factory()->createOne(['wave_id' => $script->wave_id, 'agency_id' => $script->agency_id, 'market_id' => $script->market_id]);
        foreach ([
            ['kind' => 'scripts', 'wave_creator_id' => $slot->id],
            ['kind' => 'translation', 'wave_creator_id' => null, 'script_id' => $script->id, 'language' => 'sk', 'state' => 'accepted'],
            ['kind' => 'concepts', 'wave_creator_id' => null, 'persona_id' => $plPersona->id],
        ] as $row) {
            DB::table('ai_drafts')->insert($row + [
                'ulid' => (string) Str::ulid(), 'agency_id' => $script->agency_id, 'run_id' => $plRun, 'wave_id' => $script->wave_id, 'market_id' => $script->market_id, 'persona_id' => null,
                'script_id' => null, 'language' => null, 'position' => 1, 'state' => 'proposed', 'content' => json_encode(['hook_1_audio' => "draft {$tag}"]), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $ownAttachment = [['s3_path' => "messages/{$thread->ulid}/{$tag}-own.pdf", 'name' => 'file.pdf']];
        $agencyAttachment = [['s3_path' => "messages/{$thread->ulid}/{$tag}-agency.pdf", 'name' => 'brief.pdf']];
        $ownRelationshipAttachment = [['s3_path' => "relationship-messages/{$relationshipThread->ulid}/{$tag}-own.pdf", 'name' => 'file.pdf']];
        $agencyRelationshipAttachment = [['s3_path' => "relationship-messages/{$relationshipThread->ulid}/{$tag}-agency.pdf", 'name' => 'brief.pdf']];
        $ownMessage->forceFill(['attachments' => $ownAttachment, 'edited_at' => now(), 'original_body' => "before the edit {$tag}"])->save();
        Message::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $user->id, 'body' => null, 'deleted_body' => "withdrawn {$tag}", 'deleted_at' => now(), 'deleted_by_user_id' => $user->id]);
        Message::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $agencyMember->id, 'edited_at' => now(), 'original_body' => "agency original {$tag}", 'deleted_body' => "agency withdrawn {$tag}"]);
        Message::factory()->attachmentOnly($agencyAttachment)->createOne(['thread_id' => $thread->id, 'sender_user_id' => $agencyMember->id]);
        $ownRelationshipMessage->forceFill(['attachments' => $ownRelationshipAttachment, 'edited_at' => now(), 'original_body' => "before the edit {$tag}"])->save();
        RelationshipMessage::factory()->createOne(['thread_id' => $relationshipThread->id, 'sender_user_id' => $user->id, 'body' => null, 'deleted_body' => "withdrawn {$tag}", 'deleted_at' => now(), 'deleted_by_user_id' => $user->id]);
        RelationshipMessage::factory()->createOne(['thread_id' => $relationshipThread->id, 'sender_user_id' => $agencyMember->id, 'edited_at' => now(), 'original_body' => "agency original {$tag}", 'deleted_body' => "agency withdrawn {$tag}"]);
        RelationshipMessage::factory()->attachmentOnly($agencyRelationshipAttachment)->createOne(['thread_id' => $relationshipThread->id, 'sender_user_id' => $agencyMember->id]);

        // 4d — JSON scrubs.
        Notification::factory()->count(2)->create(['recipient_user_id' => $user->id, 'data' => ['agency_name' => 'Acme']]);
        Notification::factory()->ofType(NotificationType::AssignmentDraftApproved)->createOne([
            'recipient_user_id' => $agencyMember->id, 'actor_user_id' => $user->id,
            'subject_type' => $thread->getMorphClass(), 'subject_id' => $thread->id,
            'data' => ['sender_name' => "Subject {$tag}", 'campaign_name' => 'C'],
        ]);
        Notification::factory()->createOne([
            'recipient_user_id' => $agencyMember->id, 'actor_user_id' => $user->id, 'data' => ['campaign_name' => 'no name key here'],
        ]);
        Notification::factory()->createOne([
            'recipient_user_id' => $agencyMember->id, 'actor_user_id' => null,
            'subject_type' => $assignment->getMorphClass(), 'subject_id' => $assignment->id,
            'data' => ['creator_name' => "Display {$tag}", 'campaign_name' => 'C'],
        ]);
        Notification::factory()->createOne([
            'recipient_user_id' => $agencyMember->id, 'actor_user_id' => null,
            'subject_type' => $relation->getMorphClass(), 'subject_id' => $relation->id,
            'data' => ['counterparty_name' => "Display {$tag}"],
        ]);
        DB::table('tracked_jobs')->insert([
            'ulid' => (string) Str::ulid(), 'kind' => 'bulk_creator_invitation', 'status' => 'completed', 'progress' => 1,
            'result' => json_encode(['failures' => [['row' => 2, 'email' => $email, 'reason' => 'x'], ['row' => 3, 'email' => "other-{$tag}@example.test", 'reason' => 'y']]], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('integration_events')->insert([
            ['provider' => 'mock', 'provider_event_id' => "evt-{$tag}-1", 'event_type' => 'kyc.decision', 'payload' => json_encode(['session' => $kycSessionId, 'result' => 'approved'], JSON_THROW_ON_ERROR), 'received_at' => now()],
            ['provider' => 'mock', 'provider_event_id' => "evt-{$tag}-2", 'event_type' => 'kyc.decision', 'payload' => json_encode(['erased' => true], JSON_THROW_ON_ERROR), 'received_at' => now()],
            ['provider' => 'mock', 'provider_event_id' => "evt-{$tag}-3", 'event_type' => 'kyc.decision', 'payload' => json_encode(['session' => 'unrelated-session-id-1234'], JSON_THROW_ON_ERROR), 'received_at' => now()],
        ]);

        // 4e — audit rows (S1 x2 here; S2, S3 and S4 arrive from the model trait on create).
        AuditLog::factory()->count(2)->create(['actor_type' => 'user', 'actor_id' => $user->id, 'action' => AuditAction::AuthLoginSucceeded]);
        AuditLog::factory()->createOne(['actor_type' => 'system', 'actor_id' => null, 'action' => AuditAction::AuthLoginFailed, 'metadata' => ['email' => $email, 'reason' => 'unknown_email']]);

        $files = [
            'delete' => [
                "{$own}/avatar/{$tag}-current.jpg", "{$own}/cover-{$tag}.jpg",
                "{$own}/portfolio/{$tag}-1.jpg", "{$own}/portfolio/thumbs/{$tag}-1.jpg", "{$own}/portfolio/{$tag}-2.jpg",
                "{$own}/avatar/{$tag}-replaced-long-ago.jpg", // no row points at it any more
                $ownAttachment[0]['s3_path'], $ownRelationshipAttachment[0]['s3_path'],
            ],
            'keep' => [
                "{$own}/drafts/{$tag}-draft.mp4", // decision D-C: kept
                $agencyAttachment[0]['s3_path'], $agencyRelationshipAttachment[0]['s3_path'], // another person's, same prefix
            ],
        ];
        sort($files['delete']);
        sort($files['keep']);

        return new self($user, $creator, $email, $kycSessionId, $agencyMember, $files);
    }

    private static function failedJob(string $payload, string $exception): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'sync', 'queue' => 'default',
            'payload' => $payload, 'exception' => $exception, 'failed_at' => now(),
        ]);
    }
}
