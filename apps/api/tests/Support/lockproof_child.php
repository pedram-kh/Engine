<?php

/*
 * PL close-out R1: one side of a two-connection lock proof (PostgreSQL only). Boots the app in its own process, optionally waits on
 * the advisory lock the parent holds (the barrier), runs ONE real service call and prints the outcome as one JSON line. Never part
 * of a request path; only the lock-proof tests spawn it, and it refuses a database that is not a throwaway `_test` database.
 *
 * ops (PL-6X.2: team_invite, file_start, file_complete, person_remove, request_withdraw): handoff_send, handoff_decline, handoff_sweep (PL-6.2), wave_link (WaveService::update with a campaign), step_add (WaveStepService::add), hook_save (ScriptHookService::update),
 *      person_add (ClientPeopleService::add), questionnaire_answer (QuestionnaireService::answer, PL-6X.1), footage_start, extra_start (PL-6X.1, FootageExtras::start), footage_complete, footage_submit, footage_approve, handoff_update (PL-6.3; they share a file-backed store, `store_dir`).
 *      PL-7.1: editing_claim, editing_assign (EditingAssignments), footage_refilm (FootageReviewService::refilm). `editing: true` turns
 *      `editing_enabled` on for this child only when a proof asks for it, so the earlier proofs run exactly as before.
 *      PL-7.1 Part R: member_remove (MemberRemoval::remove, `member_id`), invitation_accept (AgencyInvitationService::accept,
 *      `invitation_id`), kit_complete (BrandKit::complete, `upload`).
 *      PL-7.2: ad_start (EditingAdUploads::start, `ad`, `size`), ad_complete (EditingAdUploads::complete, `upload`), ad_submit
 *      (EditingAdReader::submit, `job`), ads_read (EditingAdReader::page, `job`: the lazy slots), editing_unassign as above.
 */

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Exceptions\InvitationAcceptRefusedException;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Agencies\Services\AgencyInvitationService;
use App\Modules\Agencies\Services\MemberRemoval;
use App\Modules\Agencies\Services\MemberRemovalRefused;
use App\Modules\Ai\Drafting\Asked;
use App\Modules\Ai\Drafting\Place;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Services\AiDecisions;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Ai\Services\AiRuns;
use App\Modules\Ai\Services\AiWriter;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Services\BrandKit;
use App\Modules\Editing\Services\ClientAdBatches;
use App\Modules\Editing\Services\ClientAdConversation;
use App\Modules\Editing\Services\ClientAdDrafts;
use App\Modules\Editing\Services\ClientAdFeedback;
use App\Modules\Editing\Services\ClientAdMedia;
use App\Modules\Editing\Services\ClientAdSubmit;
use App\Modules\Editing\Services\EditingAdReader;
use App\Modules\Editing\Services\EditingAdUploads;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Editing\Services\EditingComments;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Editing\Services\EditingReview;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Services\ClientAccessViolation;
use App\Modules\Portal\Services\ClientFiles;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Portal\Services\ClientTeamService;
use App\Modules\Portal\Services\FileRequestService;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageExtras;
use App\Modules\Strategy\Footage\FootageRefused;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffCreatorService;
use App\Modules\Strategy\Handoff\HandoffRefused;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Handoff\HandoffSweeper;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Features\WavesEnabled;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use App\Modules\Waves\Services\WaveRuleViolation;
use App\Modules\Waves\Services\WaveService;
use App\Modules\Waves\Services\WaveStepService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\FileFootageStorage;

$base = dirname(__DIR__, 2);
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$args = json_decode((string) base64_decode((string) ($argv[1] ?? ''), true), true, 512, JSON_THROW_ON_ERROR);

$database = (string) DB::connection()->getDatabaseName();
if (! str_ends_with($database, '_test')) {
    fwrite(STDOUT, (string) json_encode(['error' => 'refusing a database that is not a throwaway _test database']));
    exit(2);
}

Feature::activate(WavesEnabled::NAME);
Feature::activate(StrategyEnabled::NAME);
Feature::activate(CreatorsScriptsEnabled::NAME);
Feature::activate(PortalEnabled::NAME);
Feature::activate(ClientOnboardingEnabled::NAME);
Feature::activate(HandoffEnabled::NAME);
if (($args['editing'] ?? false) === true) {
    Feature::activate(EditingEnabled::NAME);
}
config(['queue.default' => 'null']);
app(TenancyContext::class)->setAgencyId((int) $args['agency_id']);

$agency = Agency::query()->withoutGlobalScopes()->whereKey($args['agency_id'])->firstOrFail();
$brand = Brand::withoutGlobalScopes()->whereKey($args['brand_id'])->firstOrFail();
$wave = isset($args['wave_id']) ? Wave::withoutGlobalScopes()->whereKey($args['wave_id'])->firstOrFail() : null;
$actor = User::query()->whereKey($args['user_id'])->firstOrFail();

if ((int) ($args['barrier'] ?? 0) > 0) {
    DB::select('select pg_advisory_lock(?)', [(int) $args['barrier']]);
    DB::select('select pg_advisory_unlock(?)', [(int) $args['barrier']]);
}

if (isset($args['store_dir'])) {
    app()->instance(FootageStorage::class, new FileFootageStorage((string) $args['store_dir']));
}

$out = ['side' => $args['side'] ?? ''];
try {
    switch ($args['op']) {
        case 'wave_link':
            app(WaveService::class)->update($agency, $brand, $wave ?? throw new RuntimeException('wave_id needed'), ['campaign_id' => (string) $args['campaign']]);
            break;
        case 'step_add':
            $step = app(WaveStepService::class)->add($brand, $wave ?? throw new RuntimeException('wave_id needed'), $actor, ['stream' => (string) $args['stream'], 'name' => (string) $args['name']]);
            $out['position'] = $step->position;
            break;
        case 'hook_save':
            app(ScriptHookService::class)->update($brand, $wave ?? throw new RuntimeException('wave_id needed'), $actor, (string) $args['script'], (string) $args['hook'], ['texts' => ['audio' => ['en' => (string) $args['text']]]], (int) $args['revision']);
            break;
        case 'person_add':
            app(ClientPeopleService::class)->add($agency, $brand, $actor, (string) $args['name'], (string) $args['email']);
            break;
        case 'questionnaire_answer':
            // PL-6X.1: one autosave by one client person (a revision of 0 means "I saw no answer").
            app(QuestionnaireService::class)->answer(ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail(), (string) $args['key'], $args['value'], (int) $args['revision']);
            break;
        case 'team_invite':
            // PL-6X.2: one colleague invitation by one client person (ClientTeamService::invite).
            $r = app(ClientTeamService::class)->invite(ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail(), (string) $args['name'], (string) $args['email']);
            $out['person'] = $r->id;
            break;
        case 'file_start':
            $r = app(ClientFiles::class)->start(ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail(), (string) $args['filename'], (int) $args['bytes'], (string) $args['mime'], isset($args['request']) ? (string) $args['request'] : null);
            $out['upload'] = $r['upload'];
            break;
        case 'file_complete':
            $r = app(ClientFiles::class)->complete(ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail(), (string) $args['upload']);
            $out['request_closed'] = $r['request_closed'] ?? null;
            $out['fulfilled_request'] = $r['fulfilled_request'] ?? null;
            break;
        case 'person_remove':
            app(ClientPeopleService::class)->removeAccess($agency, $brand, $actor, ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail());
            break;
        case 'request_withdraw':
            app(FileRequestService::class)->withdraw($agency, $brand, $actor, FileRequest::query()->withoutGlobalScopes()->where('ulid', (string) $args['request'])->firstOrFail());
            break;
        case 'handoff_send':
            app(HandoffSendService::class)->send($brand, $wave ?? throw new RuntimeException('wave_id needed'), $agency, $actor, (string) $args['slot'], ['acknowledge_warnings' => true]);
            break;
        case 'handoff_decline':
            app(HandoffCreatorService::class)->decline(Creator::query()->whereKey($args['creator_id'])->firstOrFail(), $actor, (string) $args['assignment'], (string) ($args['reason'] ?? 'Not available.'));
            break;
        case 'handoff_sweep':
            $res = app(HandoffSweeper::class)->run(CarbonImmutable::parse((string) $args['now']));
            $out['sent'] = $res['reminders'] + $res['overdue'] + $res['alerts'];
            break;
        case 'footage_start':
            $r = app(FootageCreatorService::class)->start(Creator::query()->whereKey($args['creator_id'])->firstOrFail(), $actor, (string) $args['assignment'], (string) $args['footage_slot'], ['size' => (int) $args['input']['size'], 'filename' => isset($args['input']['filename']) ? (string) $args['input']['filename'] : null, 'mime' => isset($args['input']['mime']) ? (string) $args['input']['mime'] : null, 'last_modified' => null]);
            $out['clip'] = $r['clip'];
            break;
        case 'extra_start':
            // PL-6X.1: one "extra file" started on a script (the 30-a-script cap is decided inside this call).
            app(FootageExtras::class)->start(Creator::query()->whereKey($args['creator_id'])->firstOrFail(), $actor, (string) $args['assignment'], (string) $args['script'], ['size' => (int) $args['input']['size'], 'filename' => (string) $args['input']['filename'], 'mime' => (string) $args['input']['mime']]);
            break;
        case 'footage_complete':
            app(FootageCreatorService::class)->complete(Creator::query()->whereKey($args['creator_id'])->firstOrFail(), $actor, (string) $args['assignment'], (string) $args['clip']);
            break;
        case 'footage_submit':
            app(FootageSubmitService::class)->submit(Creator::query()->whereKey($args['creator_id'])->firstOrFail(), $actor, (string) $args['assignment'], true);
            break;
        case 'footage_approve':
            app(FootageReviewService::class)->approve($wave ?? throw new RuntimeException('wave_id needed'), $actor, (string) $args['slot'], (string) $args['clip']);
            break;
        case 'handoff_update':
            app(HandoffSendService::class)->update($brand, $wave ?? throw new RuntimeException('wave_id needed'), $agency, $actor, (string) $args['slot']);
            break;
        case 'editing_claim':
            app(EditingAssignments::class)->claim($agency, $actor, (string) $args['job']);
            break;
        case 'editing_assign':
            app(EditingAssignments::class)->assign($agency, $actor, (string) $args['job'], (string) $args['editor'], (int) $args['revision']);
            break;
        case 'editing_release':
            app(EditingAssignments::class)->release($agency, $actor, (string) $args['job'], (int) $args['revision']);
            break;
        case 'editing_release_many':
            $out['out'] = app(EditingAssignments::class)->releaseMany($agency, $actor, $wave->ulid ?? throw new RuntimeException('wave_id needed'), [(string) $args['job']]);
            break;
        case 'editing_unassign':
            app(EditingAssignments::class)->unassign($agency, $actor, (string) $args['job'], (int) $args['revision']);
            break;
        case 'footage_refilm':
            app(FootageReviewService::class)->refilm($wave ?? throw new RuntimeException('wave_id needed'), $actor, (string) $args['slot'], (string) $args['clip'], 'Again please.');
            break;
        case 'member_remove':
            app(MemberRemoval::class)->remove($agency, $actor, User::query()->whereKey($args['member_id'])->firstOrFail(), 'Removed in a lock proof.');
            break;
        case 'invitation_accept':
            app(AgencyInvitationService::class)->accept(AgencyUserInvitation::query()->withoutGlobalScopes()->whereKey($args['invitation_id'])->firstOrFail(), $actor);
            break;
        case 'kit_complete':
            app(BrandKit::class)->complete($agency, $actor, (string) $args['upload']);
            break;
        case 'ad_start':
            $r = app(EditingAdUploads::class)->start($agency, $actor, (string) $args['ad'], (int) $args['size'], 'cut.mp4', 'video/mp4', null);
            $out['upload'] = $r['upload'];
            break;
        case 'ad_complete':
            $r = app(EditingAdUploads::class)->complete($agency, $actor, (string) $args['upload'], ['width' => null, 'height' => null, 'duration_ms' => null]);
            $out['number'] = $r['number'] ?? null;
            break;
        case 'ad_submit':
            app(EditingAdReader::class)->submit($agency, $actor, (string) $args['job']);
            break;
        case 'ads_read':
            $r = app(EditingAdReader::class)->page($agency, $actor, (string) $args['job']);
            $out['ads'] = array_map(static fn (array $a): string => (string) $a['id'], $r['ads']);
            break;
            // PL-7.3: the review and the revision round.
        case 'ad_approve':
            app(EditingReview::class)->approve($agency, $actor, (string) $args['ad'], (string) $args['version']);
            break;
        case 'ad_changes':
            app(EditingReview::class)->changes($agency, $actor, (string) $args['ad'], (string) $args['version'], (string) ($args['note'] ?? 'Again please.'));
            break;
        case 'job_resubmit':
            app(EditingReview::class)->resubmit($agency, $actor, (string) $args['job']);
            break;
        case 'comment_add':
            $r = app(EditingComments::class)->create($agency, $actor, (string) $args['version'], (int) ($args['at_ms'] ?? 100), 'A comment in a lock proof.', null, (string) $args['request_id']);
            $out['created'] = $r['created'];
            break;
        case 'comment_reply':   // PL-7.3 walk C1: a reply under a comment (`comment`, `request_id`)
            $r = app(EditingComments::class)->reply($agency, $actor, (string) $args['comment'], 'A reply in a lock proof.', (string) $args['request_id']);
            $out['created'] = $r['created'];
            break;
            // PL-8 Stage 1 Part 1. The client side acts as a brand person (`person_id`, `item_id`), the agency side as `user_id`.
        case 'client_decide':
            $person = ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail();
            $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($args['item_id'])->firstOrFail();
            app(ClientAdDrafts::class)->decide($person, $item, (string) $args['decision'], isset($args['note']) ? (string) $args['note'] : null, (int) $args['revision']);
            break;
        case 'client_comment':
            $person = ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail();
            $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($args['item_id'])->firstOrFail();
            app(ClientAdConversation::class)->post($person, $item, 100, 'A client comment in a lock proof.', null, (string) $args['request_id']);
            break;
        case 'batch_send':
            Feature::activate(ClientAdReviewEnabled::NAME);
            $r = app(ClientAdBatches::class)->send($agency, $actor, (string) $args['wave'], (string) $args['name'], [(string) $args['job']], true, null);
            $out['batch'] = $r['id'];
            break;
        case 'batch_withdraw':
            app(ClientAdBatches::class)->withdraw($agency, $actor, (string) $args['batch']);
            break;
            // PL-8 Stage 1 Part 2: Submit (`person_id`, `batch_id`, `send_number`, `request_id`), send again (`batch`), Send to editor
            // (`submission`), and the brand's play of an item (`item_id`): it prints only whether the link names the SENT version's key
            // (`sent_key`) or the newer one's (`new_key`, the version `new_version_id`); never the link.
        case 'client_submit':
            Feature::activate(ClientAdReviewEnabled::NAME);
            $person = ClientPerson::query()->withoutGlobalScopes()->whereKey($args['person_id'])->firstOrFail();
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($args['batch_id'])->firstOrFail();
            $r = app(ClientAdSubmit::class)->submit($person, $batch, (int) $args['send_number'], (string) $args['request_id']);
            $out['created'] = $r['created'];
            break;
        case 'batch_send_again':
            Feature::activate(ClientAdReviewEnabled::NAME);
            app(ClientAdBatches::class)->sendAgain($agency, $actor, (string) $args['batch']);
            break;
        case 'send_to_editor':
            Feature::activate(ClientAdReviewEnabled::NAME);
            app(ClientAdFeedback::class)->sendToEditor($agency, $actor, (string) $args['submission'], []);
            break;
        case 'client_play':
            $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($args['item_id'])->firstOrFail();
            $url = (string) ClientAdMedia::play($item)['url'];
            $sent = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->value('object_key');
            $new = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($args['new_version_id'])->value('object_key');
            $out['sent_key'] = $sent !== '' && str_contains(rawurldecode($url), $sent);
            $out['new_key'] = $new !== '' && str_contains(rawurldecode($url), $new);
            break;
            // PL-9.1: one AI draft asked for (`kind`, for the matrix `market_id`), one limit set by a platform admin (`micros`), one answer of
            // the pretend model saved by the worker (`run_id`), and drafts accepted (`drafts`).
        case 'ai_ask':
            Feature::activate(AiEnabled::NAME);
            $market = isset($args['market_id']) ? WaveMarket::query()->withoutGlobalScopes()->whereKey($args['market_id'])->firstOrFail() : null;
            $r = app(AiRuns::class)->ask(AiKind::from((string) $args['kind']), $brand, $wave ?? throw new RuntimeException('wave_id needed'), new Place($market), new Asked, $actor);
            $out['run'] = $r['run']->id;
            $out['started'] = $r['started'];
            break;
        case 'ai_write':
            Feature::activate(AiEnabled::NAME);
            app(AiWriter::class)->write((int) $args['run_id']);
            break;
        case 'ai_accept':
            Feature::activate(AiEnabled::NAME);
            app(AiDecisions::class)->accept($brand, $wave ?? throw new RuntimeException('wave_id needed'), $actor, $args['drafts']);
            break;
        default:
            throw new RuntimeException('unknown op');
    }
    $out['result'] = 'ok';
} catch (WaveRuleViolation|StrategyRuleViolation $e) {
    $out['result'] = $e->errorCode;
} catch (HandoffRefused|FootageRefused|EditingRefused $e) {
    $out['result'] = $e->errorCode;
} catch (MemberRemovalRefused $e) {
    $out['result'] = $e->refusal;
} catch (InvitationAcceptRefusedException $e) {
    $out['result'] = $e->refusal;
} catch (QuestionnaireRefused $e) {
    $out['result'] = $e->errorCode;
    $theirs = $e->meta['theirs'] ?? null;
    $out['theirs_value'] = $theirs?->value;
    $out['theirs_by'] = $theirs?->answered_by_client_person_id;
} catch (ClientAccessViolation|AiRefused $e) {
    $out['result'] = $e->errorCode;
} catch (Throwable $e) {
    $out['result'] = 'exception:'.get_class($e);
    $out['why'] = substr($e->getMessage(), 0, 200);
}
fwrite(STDOUT, (string) json_encode($out));
