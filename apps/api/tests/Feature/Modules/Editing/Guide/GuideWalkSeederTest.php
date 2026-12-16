<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Boards\Support\BoardDefaults;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Enums\CampaignType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientPersonInviter;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Questionnaire\Models\BrandClientSetting;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use App\Modules\Portal\Services\ClientNotifyService;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Waves\Enums\WaveStepSource;
use App\Modules\Waves\Enums\WaveStepStatus;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveStep;
use App\Modules\Waves\Steps\WaveTrackerCalculator;
use Database\Seeders\GuideWalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * The picture user guide: one invented example, brought in steps to the state each stage's pictures need, by the product's own calls.
 * The store is faked as in the PL-7.3 walk seeder's test.
 */

function guideStore(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guidePutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guideStore()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guideSeed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/** @return array<string, mixed> script, brief, job, editor, batch, decisions, comments, submitted */
function guideState(): array
{
    $ids = GuideWalkSeeder::ids();
    $slot = DB::table('wave_creators')->where('ulid', $ids['slot'])->value('id');
    $briefed = $slot !== null && DB::table('handoff_briefs')->where('wave_creator_id', $slot)->exists();
    $job = DB::table('editing_jobs')->where('ulid', $ids['job']);
    $state = (clone $job)->value('state');
    $editor = (clone $job)->value('editor_user_id');

    return [
        'script' => $ids['script'] === null ? null : (string) DB::table('wave_scripts')->where('ulid', $ids['script'])->value('status'),
        'brief' => ! $briefed ? null : (DB::table('handoff_briefs')->where('wave_creator_id', $slot)->value('acknowledged_at') === null ? 'sent' : 'acknowledged'),
        'job' => $state === null ? null : (string) $state,
        'editor' => $editor === null ? null : (string) User::query()->whereKey($editor)->value('email'),
        'batch' => DB::table('client_ad_batch_items')->count(),
        'decisions' => DB::table('client_ad_drafts')->orderBy('id')->pluck('decision')->all(),
        'comments' => DB::table('editing_comments')->where('author_kind', 'client')->count(),
        'submitted' => DB::table('client_ad_submissions')->count(),
    ];
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guideStore(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guidePutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guidePutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('moves the one example from step to step: script, brief, editor, client review', function (): void {
    guideSeed('scripts');
    expect(guideState())->toMatchArray(['script' => 'draft', 'brief' => null, 'job' => null, 'batch' => 0])
        ->and(Agency::query()->where('slug', GuideWalkSeeder::AGENCY_SLUG)->value('name'))->toBe('Catalyst')
        ->and(DB::table('wave_script_lines')->where('script_id', DB::table('wave_scripts')->value('id'))->count())->toBe(4)
        // Mira films for the first persona, and the script is written in English and in Slovak, by a person (no AI mark).
        ->and(DB::table('wave_creators')->value('persona_id'))->toBe(DB::table('wave_personas')->orderBy('id')->value('id'))
        ->and(DB::table('wave_script_hook_texts')->where('field', 'audio')->orderBy('language')->pluck('language')->unique()->values()->all())->toBe(['en', 'sk'])
        ->and(DB::table('wave_script_line_texts')->where('language', 'sk')->count())->toBe(4)
        ->and(DB::table('wave_script_line_texts')->where('origin', '!=', 'manual')->count())->toBe(0);

    guideSeed('brief');
    expect(guideState())->toMatchArray(['script' => 'approved', 'brief' => 'sent', 'job' => null]);

    guideSeed('job');
    expect(guideState())->toMatchArray(['brief' => 'acknowledged', 'editor' => GuideWalkSeeder::EDNA, 'batch' => 0])
        ->and(DB::table('editing_job_messages')->count())->toBe(2);

    guideSeed('batch');
    expect(guideState())->toMatchArray(['batch' => 3, 'decisions' => ['changes_requested', 'approved'], 'comments' => 1, 'submitted' => 0]);

    // The example is already there: a second run moves nothing.
    $rows = [DB::table('client_ad_batches')->count(), DB::table('waves')->count(), DB::table('users')->count()];
    guideSeed('batch');
    expect([DB::table('client_ad_batches')->count(), DB::table('waves')->count(), DB::table('users')->count()])->toBe($rows);
});

it('stops at each step of stages 06 and 07 and goes on from there (each stage in its own file)', function (): void {
    $wave = fn () => DB::table('waves')->where('name', GuideWalkSeeder::WAVE)->value('id');

    // "decisions": the creators and the scripts are shared and the script is sent; Vera has decided nothing, no brief dates yet.
    guideSeed('decisions');
    expect(DB::table('wave_client_shares')->where('wave_id', $wave())->whereIn('section', ['creators', 'scripts'])->count())->toBe(2)
        ->and(DB::table('wave_script_versions')->count())->toBe(1)
        ->and(guideState())->toMatchArray(['brief' => null])
        ->and(DB::table('wave_handoff_settings')->where('wave_id', $wave())->whereNotNull('ack_by_on')->exists())->toBeFalse();

    // "handoff": Vera has approved Mira and her script; the brief's dates are set, and the brief is not sent.
    guideSeed('handoff');
    expect(guideState())->toMatchArray(['script' => 'approved', 'brief' => null])
        ->and(DB::table('wave_handoff_settings')->where('wave_id', $wave())->whereNotNull('ack_by_on')->exists())->toBeTrue()
        ->and(DB::table('wave_script_versions')->count())->toBe(1);

    // "brief", then "footage": sent; then read, filmed and submitted, and no editor yet.
    guideSeed('brief');
    expect(guideState())->toMatchArray(['brief' => 'sent'])
        ->and(DB::table('footage_submissions')->where('state', 'submitted')->exists())->toBeFalse();
    guideSeed('footage');
    expect(guideState())->toMatchArray(['brief' => 'acknowledged', 'editor' => null])
        ->and(DB::table('footage_submissions')->where('state', 'submitted')->count())->toBe(1);

    // Already there: a second run moves nothing (the step is found again from the data).
    $rows = [DB::table('footage_submissions')->count(), DB::table('handoff_briefs')->count(), DB::table('wave_script_versions')->count()];
    guideSeed('footage');
    expect([DB::table('footage_submissions')->count(), DB::table('handoff_briefs')->count(), DB::table('wave_script_versions')->count()])->toBe($rows);
});

it('makes only invented people: guide addresses, no avatar, no other brand or agency', function (): void {
    guideSeed('batch');
    $emails = User::query()->pluck('email')->all();
    foreach ($emails as $email) {
        expect($email)->toEndWith(GuideWalkSeeder::DOMAIN);
    }
    expect(DB::table('client_people')->orderBy('id')->pluck('email_normalized')->all())->toBe([GuideWalkSeeder::VERA, GuideWalkSeeder::THEO, GuideWalkSeeder::IVO, GuideWalkSeeder::UNA])
        ->and(DB::table('creators')->whereNotNull('avatar_path')->count())->toBe(0)
        ->and(DB::table('agencies')->pluck('name')->all())->toBe(['Catalyst'])
        ->and(DB::table('brands')->pluck('name')->all())->toBe(['Oatvane']);
});

it('brings the onboarding to the state of stage 01: people, a questionnaire partly answered, a thread, requests and files', function (): void {
    guideSeed('onboarding');
    $person = static fn (string $email): int => ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', $email)->firstOrFail()->id;
    [$vera, $theo, $una] = [$person(GuideWalkSeeder::VERA), $person(GuideWalkSeeder::THEO), $person(GuideWalkSeeder::UNA)];
    $q = BrandQuestionnaire::query()->withoutGlobalScopes()->firstOrFail();
    $answers = BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->where('questionnaire_id', $q->id)->get()->keyBy('question_key');

    // Nobody has signed in yet (the pictures sign in for real); Ivo's access is taken away; Una was added by Vera, Theo by Ada.
    expect(ClientPerson::query()->withoutGlobalScopes()->orderBy('id')->pluck('status', 'email_normalized')->all())->toBe([
        GuideWalkSeeder::VERA => 'invited', GuideWalkSeeder::THEO => 'invited', GuideWalkSeeder::IVO => 'removed', GuideWalkSeeder::UNA => 'invited',
    ])
        // Una's inviter is Vera; control for "Theo was not added by a client": the inviters table holds Una only.
        ->and(ClientPersonInviter::query()->withoutGlobalScopes()->pluck('invited_by_client_person_id', 'client_person_id')->all())->toBe([$una => $vera])
        // Sent (control) and not submitted.
        ->and($q->sent_by_user_id)->toBe(User::query()->where('email', GuideWalkSeeder::ADA)->value('id'))
        ->and($q->submitted_at)->toBeNull()
        // Vera's answers and Theo's one; "What worked best" is empty for the two-editors picture (01-10), and the spend range too.
        ->and($answers->count())->toBe(20)
        ->and($answers->get('roas_target')?->answered_by_client_person_id)->toBe($theo)
        ->and($answers->get('cpa_target')?->answered_by_client_person_id)->toBe($vera)
        ->and($answers->has('worked_best'))->toBeFalse()
        ->and($answers->has('spend_range'))->toBeFalse()
        // control for the two above: an answered question of the same sections is there.
        ->and($answers->has('goal_primary'))->toBeTrue()
        // The kick-off booking link and the brand's own contacts, as Ada saves them in the brand page's Questionnaire card.
        ->and(BrandClientSetting::query()->withoutGlobalScopes()->firstOrFail()->only(['booking_url', 'meta_partner_id', 'design_contact_email']))->toBe([
            'booking_url' => 'https://meet.example.test/catalyst/oatvane-kick-off', 'meta_partner_id' => '7700112233', 'design_contact_email' => 'design'.GuideWalkSeeder::DOMAIN,
        ]);

    // Ada's question on the CPA target and Vera's reply in the same thread.
    $thread = BrandQuestionnaireComment::query()->withoutGlobalScopes()->orderBy('id')->get();
    expect($thread->map(fn (BrandQuestionnaireComment $c): array => [$c->question_key, $c->author_kind, $c->client_person_id])->all())
        ->toBe([['cpa_target', 'agency', null], ['cpa_target', 'client', $vera]])
        ->and($thread->pluck('parent_id')->all())->toBe([null, $thread->first()?->id]);

    // Two requests: the logo answered by Vera's file with a note, the photos open. Vera's other file answers no request.
    $requests = FileRequest::query()->withoutGlobalScopes()->orderBy('id')->get();
    $marks = BrandClientFile::query()->withoutGlobalScopes()->orderBy('id')->get();
    expect($requests->map(fn (FileRequest $r): array => [$r->title, $r->status])->all())->toBe([['Logo files', 'fulfilled'], ['Product photos', 'open']])
        ->and($marks->pluck('file_request_id')->all())->toBe([$requests->first()?->id, null])
        // the first has a note; control for "no note": the second has none.
        ->and($marks->map(fn (BrandClientFile $m): bool => $m->note !== null)->all())->toBe([true, false])
        ->and($marks->pluck('uploaded_by_client_person_id')->unique()->all())->toBe([$vera]);

    // The agency's brief: a brand file of type brief, uploaded by Ada and by no client person; control: Vera's three files are hers.
    expect(BrandFile::query()->withoutGlobalScopes()->where('file_type', 'brief')->get(['uploaded_by_user_id', 'uploaded_by_client_person_id'])->toArray())
        ->toBe([['uploaded_by_user_id' => User::query()->where('email', GuideWalkSeeder::ADA)->value('id'), 'uploaded_by_client_person_id' => null]])
        ->and(BrandFile::query()->withoutGlobalScopes()->where('uploaded_by_client_person_id', $vera)->count())->toBe(3)
        // Mira is on the roster: the step is done (reached()).
        ->and(User::query()->where('email', GuideWalkSeeder::MIRA)->exists())->toBeTrue();
});

it('brings the wave to the state of stage 02: a planned tracker with one stream late, the wave board, Mira invited and Lena accepted', function (): void {
    guideSeed('wave');
    $wave = Wave::query()->withoutGlobalScopes()->where('name', GuideWalkSeeder::WAVE)->firstOrFail();
    $steps = WaveStep::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->get();
    $byKey = $steps->keyBy('step_key');
    $ada = User::query()->where('email', GuideWalkSeeder::ADA)->firstOrFail();
    $today = WaveTrackerCalculator::todayFor($ada->timezone);
    $open = $steps->filter(fn (WaveStep $s): bool => $s->status !== WaveStepStatus::Done);

    // The 24 ready-made steps, each with an owner: a member, or the Client on the three client steps.
    expect($steps)->toHaveCount(24)
        ->and($steps->filter(fn (WaveStep $s): bool => $s->owner_user_id === null && ! $s->owner_client)->count())->toBe(0)
        ->and($steps->filter(fn (WaveStep $s): bool => $s->owner_client)->pluck('step_key')->sort()->values()->all())
        ->toBe(['statics.client_feedback', 'stills.client_approval', 'ugc.client_approval'])
        ->and($steps->every(fn (WaveStep $s): bool => $s->due_on !== null))->toBeTrue()
        // Only the kick-off call is done; control: the other 23 are open.
        ->and($steps->where('status', WaveStepStatus::Done)->pluck('step_key')->all())->toBe(['ugc.kick_off_call'])
        ->and($open)->toHaveCount(23)
        // Only the stills shot list is late; control: every other open step is due today or later.
        ->and($open->filter(fn (WaveStep $s): bool => $s->due_on !== null && $s->due_on->toDateString() < $today)->pluck('step_key')->all())->toBe(['stills.shot_list'])
        ->and($open->filter(fn (WaveStep $s): bool => $s->due_on !== null && $s->due_on->toDateString() >= $today)->count())->toBe(22)
        // No strategy row was set by hand (their state is the strategy's); control: the two the plan set by hand are manual.
        ->and($steps->filter(fn (WaveStep $s): bool => $s->isStrategy() && $s->status_source === WaveStepSource::Manual)->count())->toBe(0)
        ->and($byKey->get('stills.shot_list')?->status_source)->toBe(WaveStepSource::Manual)
        ->and($byKey->get('ugc.kick_off_call')?->status_source)->toBe(WaveStepSource::Manual);

    // The wave reads "At risk · 1 stream delayed": Stills is delayed; control: UGC video and Statics are on track.
    $streams = WaveTrackerCalculator::streams($steps, $today);
    expect(WaveTrackerCalculator::health($streams))->toBe(['status' => 'at_risk', 'delayed_streams' => 1])
        ->and(array_column($streams, 'status', 'stream'))->toBe(['ugc_video' => 'on_track', 'statics' => 'on_track', 'stills' => 'delayed']);

    // The campaign is for a wave and its board is the wave board: Invited to Dropped, each with its stage key.
    $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);
    $board = DB::table('boards')->where('campaign_id', $campaign->id)->value('id');
    expect($campaign->campaign_type)->toBe(CampaignType::ForWave)
        ->and($board)->not->toBeNull()
        ->and(DB::table('board_columns')->where('board_id', $board)->orderBy('position')->pluck('stage_key')->all())
        ->toBe(['invited', 'selected', 'filming', 'submitted', 'in_edits', 'client_review', 'approved', 'dropped']);

    // Mira is invited and has not answered; Lena accepted (a candidate of the wave). Both cards are in Invited; control for "no card
    // in a working column" (the wave link is not locked): the Invited column holds both.
    $assignment = fn (string $email) => CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)
        ->where('creator_id', Creator::query()->withoutGlobalScopes()->where('user_id', User::query()->where('email', $email)->value('id'))->value('id'))->firstOrFail();
    $mira = $assignment(GuideWalkSeeder::MIRA);
    $lena = $assignment('lena'.GuideWalkSeeder::DOMAIN);
    $columns = DB::table('board_cards')->join('board_columns', 'board_columns.id', '=', 'board_cards.column_id')
        ->pluck('board_columns.stage_key', 'board_cards.assignment_id')->all();
    expect($mira->status)->toBe(AssignmentStatus::Invited)
        ->and($lena->status)->toBe(AssignmentStatus::Contracted)
        ->and(DB::table('assignment_candidate_markers')->pluck('assignment_id')->all())->toBe([$lena->id])
        ->and(DB::table('users')->where('email', 'lena'.GuideWalkSeeder::DOMAIN)->value('name'))->toBe(GuideWalkSeeder::LENA)
        ->and($columns)->toBe([$mira->id => 'invited', $lena->id => 'invited'])
        ->and(collect($columns)->filter(fn (string $k): bool => in_array($k, BoardDefaults::waveWorkingStages(), true))->count())->toBe(0);

    // The later steps still work from here: stepScripts() finds Mira's assignment, does not invite her again, and she accepts.
    guideSeed('scripts');
    expect(CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->count())->toBe(2)
        ->and($mira->refresh()->status)->toBe(AssignmentStatus::Contracted)
        ->and(guideState()['script'])->toBe('draft');
});

it('brings the strategy to the state of stage 03: audience, a hand angle that differs, references, notes and a second wave', function (): void {
    guideSeed('strategy');
    $spring = Wave::query()->withoutGlobalScopes()->where('name', GuideWalkSeeder::WAVE)->firstOrFail();
    $sk = DB::table('wave_markets')->where('wave_id', $spring->id)->where('code', 'SK')->value('id');
    $personas = DB::table('wave_personas')->where('wave_id', $spring->id)->orderBy('id')->pluck('id')->all();
    $usps = DB::table('wave_usps')->where('wave_id', $spring->id)->orderBy('position')->pluck('id')->all();
    $user = static fn (string $email): int => (int) User::query()->where('email', $email)->value('id');

    // Three USPs under the audience title, three personas in Slovakia, the nine cells and two concepts.
    expect($spring->refresh()->usp_audience_title)->toBe(GuideWalkSeeder::AUDIENCE)
        ->and($usps)->toHaveCount(3)
        ->and($personas)->toHaveCount(3)
        ->and(DB::table('wave_matrix_cells')->where('wave_id', $spring->id)->count())->toBe(9)
        ->and(DB::table('wave_concepts')->where('wave_id', $spring->id)->count())->toBe(2);

    // SK3's hand-written angle on the first USP is kept as written; its cell is Priority with another line (the conflict of 03-10).
    [$p, $u, $text] = GuideWalkSeeder::HAND_ANGLE;
    $angles = DB::table('wave_persona_angles')->where('wave_id', $spring->id)->get();
    $hand = $angles->where('origin', 'manual');
    $cell = static fn (string $column): mixed => DB::table('wave_matrix_cells')->where('persona_id', $personas[$p])->where('usp_id', $usps[$u])->value($column);
    expect($hand->map(fn (object $a): array => [$a->persona_id, $a->usp_id, $a->explanation])->values()->all())->toBe([[$personas[$p], $usps[$u], $text]])
        ->and($cell('level'))->toBe('priority')
        ->and($cell('message_line'))->not->toBe($text)
        // control for "another line": the cell has one, and it is the matrix's own.
        ->and($cell('message_line'))->toBe('The office kettle is all you need.')
        // The other six Priority and Support cells each made their synced angle; control: seven such cells in all.
        ->and($angles->where('origin', 'matrix')->count())->toBe(6)
        ->and(DB::table('wave_matrix_cells')->where('wave_id', $spring->id)->whereIn('level', ['priority', 'support'])->count())->toBe(7);

    // The first concept has the link and the picture (ready, with its thumbnail); control: the second concept has neither.
    $concepts = DB::table('wave_concepts')->where('wave_id', $spring->id)->orderBy('id')->pluck('id')->all();
    expect(DB::table('wave_concept_links')->get(['concept_id', 'title', 'url'])->map(fn (object $l): array => (array) $l)->all())
        ->toBe([['concept_id' => $concepts[0], 'title' => GuideWalkSeeder::LINK[0], 'url' => GuideWalkSeeder::LINK[1]]])
        ->and(DB::table('wave_concept_images')->get(['concept_id', 'status', 'original_filename'])->map(fn (object $i): array => (array) $i)->all())
        ->toBe([['concept_id' => $concepts[0], 'status' => 'ready', 'original_filename' => GuideWalkSeeder::PICTURE]])
        ->and(DB::table('wave_concept_images')->value('thumb_key'))->toBeString()
        ->and(DB::table('wave_concept_links')->where('concept_id', $concepts[1])->count() + DB::table('wave_concept_images')->where('concept_id', $concepts[1])->count())->toBe(0);

    // The matrix notes of Slovakia: Ada, Max, Ada's reply to Max, Sam; only the reply has a parent (Max's note).
    $notes = DB::table('wave_strategy_notes')->where('wave_id', $spring->id)->orderBy('id')->get();
    expect($notes->map(fn (object $n): array => [$n->step, $n->market_id, $n->author_user_id, $n->body])->all())->toBe([
        ['matrix', $sk, $user(GuideWalkSeeder::ADA), GuideWalkSeeder::NOTES[0]],
        ['matrix', $sk, $user(GuideWalkSeeder::MAX), GuideWalkSeeder::NOTES[1]],
        ['matrix', $sk, $user(GuideWalkSeeder::ADA), GuideWalkSeeder::NOTES[2]],
        ['matrix', $sk, $user(GuideWalkSeeder::SAM), GuideWalkSeeder::NOTES[3]],
    ])
        ->and($notes->pluck('parent_note_id')->all())->toBe([null, null, $notes->pluck('id')->all()[1], null]);

    // The second wave: Slovakia and Czechia, two personas in Slovakia and none in Czechia, no campaign, no USPs.
    $summer = Wave::query()->withoutGlobalScopes()->where('name', GuideWalkSeeder::SUMMER)->firstOrFail();
    $markets = DB::table('wave_markets')->where('wave_id', $summer->id)->pluck('id', 'code')->all();
    $byMarket = DB::table('wave_personas')->where('wave_id', $summer->id)->selectRaw('market_id, count(*) as n')->groupBy('market_id')->pluck('n', 'market_id')->all();
    $ids = GuideWalkSeeder::ids();
    expect(array_keys($markets))->toEqualCanonicalizing(['SK', 'CZ'])
        ->and(array_map('intval', $byMarket))->toBe([$markets['SK'] => 2])
        // no campaign and no USPs; control: the first wave has both.
        ->and($summer->campaign_id)->toBeNull()
        ->and($spring->campaign_id)->not->toBeNull()
        ->and(DB::table('wave_usps')->where('wave_id', $summer->id)->count())->toBe(0)
        ->and(DB::table('wave_steps')->where('wave_id', $summer->id)->count())->toBe(24)
        ->and($ids['summer'])->toBe($summer->ulid)
        ->and($ids['summer_cz'])->toBe(DB::table('wave_markets')->where('id', $markets['CZ'])->value('ulid'))
        // The guide's first wave is still the one every later step uses.
        ->and($ids['wave'])->toBe($spring->ulid);
});

it('brings the strategy to the state of stage 04: shared with Oatvane, Vera\'s answers, her comment and Ada\'s reply', function (): void {
    guideSeed('shared');
    $spring = Wave::query()->withoutGlobalScopes()->where('name', GuideWalkSeeder::WAVE)->firstOrFail();
    $sk = DB::table('wave_markets')->where('wave_id', $spring->id)->where('code', 'SK')->value('id');
    $vera = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', GuideWalkSeeder::VERA)->firstOrFail()->id;
    $user = static fn (string $email): int => (int) User::query()->where('email', $email)->value('id');
    $concepts = DB::table('wave_concepts')->where('wave_id', $spring->id)->orderBy('id')->pluck('id')->all();

    // Shared by Ada: the USPs for the whole wave, and Slovakia's personas, matrix and concepts. The list is exact, so it is also the
    // control for "Creators and Scripts are not shared yet" (stage 06 shares them).
    expect(DB::table('wave_client_shares')->where('wave_id', $spring->id)->orderBy('id')->get(['section', 'market_id', 'shared_by_user_id'])->map(fn (object $r): array => (array) $r)->all())
        ->toBe([
            ['section' => 'usps', 'market_id' => null, 'shared_by_user_id' => $user(GuideWalkSeeder::ADA)],
            ['section' => 'personas', 'market_id' => $sk, 'shared_by_user_id' => $user(GuideWalkSeeder::ADA)],
            ['section' => 'matrix', 'market_id' => $sk, 'shared_by_user_id' => $user(GuideWalkSeeder::ADA)],
            ['section' => 'concepts', 'market_id' => $sk, 'shared_by_user_id' => $user(GuideWalkSeeder::ADA)],
        ])
        // Both concepts ticked, each with its frozen copy 1; Vera approved the first; control: the second still awaits her.
        ->and(DB::table('wave_client_concepts')->where('wave_id', $spring->id)->orderBy('concept_id')->pluck('concept_id')->all())->toBe($concepts)
        ->and(DB::table('wave_concept_versions')->whereIn('concept_id', $concepts)->orderBy('concept_id')->pluck('number')->map(fn (mixed $n): int => (int) $n)->all())->toBe([1, 1])
        ->and(DB::table('wave_concepts')->where('wave_id', $spring->id)->orderBy('id')->pluck('status')->all())->toBe(['approved', 'awaiting']);

    // Each copy is the concept as it is, its picture's thumbnail included, so the approved one does not read "Changed since approval".
    // Control: a concept changed after its copy does.
    app(TenancyContext::class)->runAs($spring->agency_id, function () use ($concepts): void {
        $live = WaveConcept::query()->whereIn('id', $concepts)->orderBy('id')->get();
        $copy = json_decode((string) DB::table('wave_concept_versions')->where('concept_id', $concepts[0])->value('content'), true);
        expect($live->map(fn (WaveConcept $c): bool => ConceptVersions::changedSince($c, ConceptVersions::latest($c)))->all())->toBe([false, false])
            ->and($copy['images'][0]['has_thumbnail'] ?? null)->toBeTrue();
        $first = WaveConcept::query()->whereKey($concepts[0])->firstOrFail();
        $first->title = 'Another title';
        expect(ConceptVersions::changedSince($first, ConceptVersions::latest($first)))->toBeTrue();
    });

    // Vera's two answers, in order: changes on Slovakia's matrix, then the first concept approved. Both hers, none recorded by the agency.
    expect(DB::table('wave_client_answers')->where('wave_id', $spring->id)->orderBy('id')->get(['subject_kind', 'section_key', 'market_id', 'concept_id', 'status', 'by_kind', 'client_person_id'])->map(fn (object $r): array => (array) $r)->all())
        ->toBe([
            ['subject_kind' => 'section', 'section_key' => 'matrix', 'market_id' => $sk, 'concept_id' => null, 'status' => 'changes_requested', 'by_kind' => 'client', 'client_person_id' => $vera],
            ['subject_kind' => 'concept', 'section_key' => null, 'market_id' => $sk, 'concept_id' => $concepts[0], 'status' => 'approved', 'by_kind' => 'client', 'client_person_id' => $vera],
        ]);

    // The comments: the reason of the matrix answer opens the matrix's thread; Vera's comment on the USPs, and Ada's reply under it.
    $comments = DB::table('wave_client_comments')->where('wave_id', $spring->id)->orderBy('id')->get();
    expect($comments->map(fn (object $c): array => [$c->section_key, $c->author_kind, $c->client_person_id, $c->author_user_id, (bool) $c->is_reason, $c->body])->all())->toBe([
        ['matrix', 'client', $vera, null, true, GuideWalkSeeder::CLIENT_SAYS['matrix']],
        ['usps', 'client', $vera, null, false, GuideWalkSeeder::CLIENT_SAYS['usps']],
        ['usps', 'agency', null, $user(GuideWalkSeeder::ADA), false, GuideWalkSeeder::CLIENT_SAYS['reply']],
    ])
        ->and($comments->pluck('parent_id')->all())->toBe([null, null, $comments->pluck('id')->all()[1]]);

    // Vera has opened the four shared sections, after Ada's reply (so the portal marks nothing "New", whenever the pictures are taken).
    $seen = DB::table('client_section_views')->where('wave_id', $spring->id)->orderBy('id')->get();
    expect($seen->map(fn (object $v): array => [$v->client_person_id, $v->section, $v->market_id])->all())->toBe([
        [$vera, 'usps', null], [$vera, 'personas', $sk], [$vera, 'matrix', $sk], [$vera, 'concepts', $sk],
    ])
        ->and((string) $seen->min('first_seen_at') >= (string) $comments->last()?->created_at)->toBeTrue();

    // Her Home: one item to approve (the second concept); control: the first, approved, is not counted, though both are ticked.
    $awaiting = app(TenancyContext::class)->runAs($spring->agency_id, fn (): int => app(SharedWaveView::class)->awaiting($spring));
    expect($awaiting)->toBe(1);

    // The agency is told of Vera's two answers and her comment, in the app (Ada made the wave and shared it); Ada's own reply tells
    // nobody. Control for "Max is not told": he made and shared nothing here, and has no such row.
    $told = static fn (string $email): array => DB::table('notifications')->where('recipient_user_id', User::query()->where('email', $email)->value('id'))
        ->whereIn('type', ['wave_client_answer.recorded', 'wave_client_comment.posted'])->orderBy('type')->pluck('type')->all();
    expect($told(GuideWalkSeeder::ADA))->toBe(['wave_client_answer.recorded', 'wave_client_answer.recorded', 'wave_client_comment.posted'])
        ->and($told(GuideWalkSeeder::MAX))->toBe([])
        // Notify client was not pressed: no "new work" e-mail went to Oatvane's people.
        ->and(DB::table('client_notifications')->where('wave_id', $spring->id)->count())->toBe(0);

    // Control: pressed once now (by its service), it writes that row, for the three people with access the sheet counts.
    $sent = app(TenancyContext::class)->runAs($spring->agency_id, fn (): array => app(ClientNotifyService::class)->notify(
        Agency::query()->findOrFail($spring->agency_id), Brand::query()->findOrFail($spring->brand_id), $spring, User::query()->where('email', GuideWalkSeeder::ADA)->firstOrFail(),
    ));
    expect($sent['recipients'])->toBe(3)
        ->and(DB::table('client_notifications')->where('wave_id', $spring->id)->count())->toBe(1);
});

it('refuses to run outside local and testing', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    expect(fn () => (new GuideWalkSeeder)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing');
});

it('refuses a step it does not know', function (): void {
    GuideWalkSeeder::$until = 'approval';
    expect(fn () => (new GuideWalkSeeder)->run())->toThrow(RuntimeException::class, 'no step "approval"');
    expect(DB::table('waves')->count())->toBe(0);
});

it('the command needs a password file, sets it on every account and never prints it', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'guide');
    file_put_contents($file, 'short');
    $this->artisan('walk:seed-guide', ['--password-file' => $file, '--until' => 'scripts'])->assertFailed();
    expect(DB::table('agencies')->count())->toBe(0);

    // control: a long enough password runs, is set on the accounts, and is not printed or written into the ids file
    file_put_contents($file, 'typed-by-the-guide-run-9');
    $ids = tempnam(sys_get_temp_dir(), 'guide-ids');
    $this->artisan('walk:seed-guide', ['--password-file' => $file, '--until' => 'scripts', '--ids' => $ids])
        ->doesntExpectOutputToContain('typed-by-the-guide-run-9')
        ->assertSuccessful();
    $written = (string) file_get_contents($ids);
    expect(Hash::check('typed-by-the-guide-run-9', User::query()->where('email', GuideWalkSeeder::ADA)->value('password')))->toBeTrue()
        ->and($written)->not->toContain('typed-by-the-guide')
        ->and($written)->not->toContain('@')
        ->and(json_decode($written, true)['script'])->toBeString();
    unlink($file);
    unlink($ids);

    $source = (string) file_get_contents(base_path('database/seeders/GuideWalkSeeder.php')).(string) file_get_contents(base_path('app/Console/Commands/SeedWalkGuide.php'));
    expect(substr_count($source, "['catalyst', 'catalyst_demo']"))->toBe(2);
});
