<?php

declare(strict_types=1);

namespace Database\Seeders\Guide;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\ClientAdSubmit;
use App\Modules\Editing\Services\ClientAdWall;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl73WalkSeeder;
use Database\Seeders\Support\SeedConcept;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stage 09 of the picture guide, "The client reviews the ads": the seeder's steps after "batch" (GuideWalkSeeder: Ada sends Mira's
 * three approved ads to Oatvane; Vera has begun her review and not sent it: the pilot 09-09)
 * - "feedback": Vera decides the third ad (unless 09-10's picture did, on the portal) and submits; Ada answers her comment (the brand
 *   sees it) and writes to Edna in the internal conversation (the brand never sees it) (09-11, 09-12, 09-13);
 * - "rework": Ada sends the client's changes to Edna, with a note; Edna's round from the client is open (09-14);
 * - "again": Edna's new version of the ad Vera sent back is in, Edna resubmits, Ada approves it: ready to send again (09-15). Then the
 *   second wave, "Oatvane Summer" (stage 03), is given what the batch pictures need (below);
 * - "signed": Vera approves Summer's two-creator batch; Ada sends Mira's batch again and Vera approves the new version: both batches
 *   are approved, downloads on, the ads in the libraries (09-01, 09-16 to 09-18).
 *
 * Every batch status the agency sees is pictured once. The example's own batch holds "Waiting for the client" (step "batch"), "Feedback
 * received" ("feedback") and "Ready to send again" ("again"); the four others stand side by side on Summer's deliverables (09-01, step
 * "signed"), from four batches made here: one sent and withdrawn ("Withdrawn"), one of two creators approved ("Approved by the client"),
 * one whose changes went to Edna ("With the editor"), one whose new version waits for Ada ("New version to review"). For them Summer
 * gets a campaign (the wave page's own call), Ada activates it, and four invented creators (at the guide's domain) are brought to an
 * approved editing job each, by the product's own calls, as Pl73WalkSeeder::creatorUpTo() does (copied, with the guide's creator(),
 * Oatvane's summer words, and no Hungarian). Summer is built after the example's own steps of "again", so that Mira's batch, sent again
 * at "signed", holds the newest approval and stays the open wave of both ad libraries; Summer folds, with its count.
 *
 * In a file of its own so that the helper of stage 09 edits only this file (Pedram's ruling of 2026-12-16). Used by
 * Database\Seeders\GuideWalkSeeder, whose properties and private helpers it uses. A private helper added here starts with `s09`.
 */
trait GuideStage09
{
    /** What Ada answers under Vera's comment with the red box (the brand sees it), at the step "feedback". Invented. */
    private const string S09_REPLY = 'Thanks, Vera. We will make the label bigger and keep it on screen longer.';

    /** Ada's internal comment for Edna on the ad Vera sent back, at 0:01 (the brand never sees it). Invented. */
    private const string S09_INTERNAL = 'Edna, Vera wants the cup in the first second. Start on the close-up from the second clip.';

    /** Ada's note to Edna with "Send to editor", at the step "rework". Invented. */
    private const string S09_FORWARD = 'Start on the close-up of the cup, and make the label easy to read where Vera drew the box.';

    /** Summer's four creators, in the order they join: the e-mail's name (at the guide's domain) and the name. Invented. */
    private const array S09_CREATORS = [['eva', 'Eva Sova'], ['hana', 'Hana Breza'], ['dora', 'Dora Lipa'], ['zora', 'Zora Mak']];

    /** Summer's four batches by what they show on the deliverables (09-01): the batch's name. Invented. */
    private const array S09_BATCHES = [
        'withdrawn' => 'Eva · first look',
        'approved' => 'Eva and Hana · summer ads',
        'editor' => 'Dora · first look',
        'version' => 'Zora · first look',
    ];

    /** The three hooks of every Summer script: what is said, and the words on the screen (hook A only). Invented. */
    private const array S09_HOOKS = [
        ['Too hot to cook breakfast? Same.', 'No stove this summer'],
        ['Ninety seconds, then off to the lake.', null],
        ['My summer breakfast fits in a beach bag.', null],
    ];

    /** Vera's note when she asks for changes on the first ad of a Summer batch, by batch. Invented. */
    private const array S09_CHANGES = [
        'editor' => 'Show the lake sooner. The first two seconds are too dark.',
        'version' => 'The cup is too small in the first shot. Bring it closer.',
    ];

    private function stepFeedback(): void
    {
        $vera = $this->vera();
        $batch = $this->s09Spring();
        $items = $this->items((string) $batch->ulid);
        // Hook C: decided on the portal by 09-10's picture when it ran (its preparation presses Approve, as Vera would); else here.
        $third = (int) ClientAdBatchItem::query()->withoutGlobalScopes()->where('ulid', $items[2])->value('id');
        if (! ClientAdDraft::query()->withoutGlobalScopes()->where('item_id', $third)->exists()) {
            $this->decide($vera, $items[2], 'approved', null);
        }
        $this->s09Submit($vera, (string) $batch->ulid);

        // Ada answers Vera's comment ("Reply to the brand", 09-12), then writes to Edna in the internal conversation at 0:01: it waits
        // there for "Send to editor" (09-13) and goes to Edna with the round (09-14).
        $first = (int) ClientAdBatchItem::query()->withoutGlobalScopes()->where('ulid', $items[0])->value('id');
        $comment = (string) (EditingComment::query()->withoutGlobalScopes()->where('batch_item_id', $first)->where('author_kind', EditingComment::BY_CLIENT)
            ->whereNull('parent_id')->orderBy('id')->value('ulid') ?? throw new RuntimeException('GuideWalkSeeder: Vera\'s comment on the first ad is missing.'));
        $this->request($this->admin, 'POST', "{$this->base}/client-comments/{$comment}/replies", ['body' => self::S09_REPLY, 'request_id' => (string) Str::uuid()]);
        $ad = (string) EditingAd::query()->withoutGlobalScopes()->whereKey((int) ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($first)->value('ad_id'))->value('ulid');
        foreach ($this->s09Ads($this->p73->job($this->mira())) as $a) {
            if ($a['ad'] === $ad) {
                // As Pl73WalkSeeder::comment(), through this seeder's request() (client ad review on: the comment is held for the round).
                $this->request($this->admin, 'POST', "{$this->base}/versions/{$a['version']}/comments", [
                    'at_ms' => 1_000, 'body' => self::S09_INTERNAL, 'drawing' => null, 'request_id' => (string) Str::uuid(),
                ]);
            }
        }
        $this->flagOn();
    }

    private function stepRework(): void
    {
        // As Pl8WalkSeeder::sendToEditor(), with Ada's note for the ad Vera sent back ("Note for the editor", 09-13).
        $batch = $this->s09Spring();
        $items = $this->items((string) $batch->ulid);
        $submission = (string) ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->orderByDesc('id')->value('ulid');
        $this->request($this->admin, 'POST', "{$this->base}/client-submissions/{$submission}/send-to-editor", ['notes' => [$items[0] => self::S09_FORWARD]]);
    }

    private function stepAgain(): void
    {
        // Edna's new version of the ad sent back, her Resubmit, and Ada's approval of it: the batch is "Ready to send again" (09-15).
        $job = $this->p73->job($this->mira());
        $changed = $this->s09NewVersions($job);
        foreach ($this->s09Ads($job) as $a) {
            if (in_array($a['ad'], $changed, true)) {
                $this->s09Approve($a);
            }
        }
        $this->flagOn();

        $this->s09Summer();
    }

    private function stepSigned(): void
    {
        $vera = $this->vera();
        // Summer's two-creator batch: Vera approves its six ads and submits ("Approved by the client" on 09-01).
        $approved = $this->s09SummerBatch('approved');
        foreach ($this->items($approved) as $item) {
            $this->decide($vera, $item, 'approved', null);
        }
        $this->s09Submit($vera, $approved);

        // Last (reachedSigned() looks for it): Ada sends Mira's batch again with the new version, and Vera approves it and submits.
        $spring = (string) $this->s09Spring()->ulid;
        $this->request($this->admin, 'POST', "{$this->base}/client-batches/{$spring}/send-again", []);
        foreach ($this->items($spring) as $item) {
            $this->decide($vera, $item, 'approved', null);
        }
        $this->s09Submit($vera, $spring);
    }

    /**
     * The second wave's world for the batch statuses (09-01): its campaign, four creators with an approved job each, and four batches.
     * Every call is the product's own, as the agency, the creators, Edna and Vera would make it.
     */
    private function s09Summer(): void
    {
        $summer = Wave::query()->withoutGlobalScopes()->where('brand_id', $this->brand->id)->where('name', self::SUMMER)->firstOrFail();
        // "Create a campaign" on the wave page, then Ada makes it active with a budget and a description (the campaign page's own save;
        // a campaign for a wave needs a budget before it goes active).
        $this->request($this->admin, 'POST', $this->brandUrl()."/waves/{$summer->ulid}/campaign", ['name' => self::SUMMER.' campaign']);
        $summer->refresh();
        $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($summer->campaign_id);
        $this->request($this->admin, 'PATCH', "/api/v1/agencies/{$this->agency->ulid}/campaigns/{$campaign->ulid}", [
            'status' => 'active', 'budget_minor_units' => 1_200_000, 'budget_currency' => 'EUR',
            'description' => 'Short videos for the summer of Oatvane in Slovakia and Czechia: a cold-morning breakfast that also fits a hot one. An invented campaign.',
        ]);
        // The wave's editing settings, as GuideWalkSeeder::wave() sets them for the first wave.
        $spec = $this->request($this->admin, 'GET', "{$this->base}/waves/{$summer->ulid}/settings", []);
        $this->request($this->admin, 'PUT', "{$this->base}/waves/{$summer->ulid}/settings", [
            'aspect_ratios' => ['9:16'], 'min_seconds' => 15, 'max_seconds' => 30, 'subtitles' => null, 'placement' => null, 'end_card' => null,
            'edits_due_days_before_go_live' => 7, 'revision' => (int) ($spec['data']['revision'] ?? 0),
        ]);

        $jobs = [];
        foreach (self::S09_CREATORS as [$local, $name]) {
            $jobs[] = (string) $this->s09ApprovedJob($summer, $campaign, $local, $name)->ulid;
        }

        // Withdrawn: Eva's ads went out too early and Ada took them back before Vera looked.
        $withdrawn = $this->s09Send($summer, [$jobs[0]], self::S09_BATCHES['withdrawn'], true, null);
        $this->request($this->admin, 'POST', "{$this->base}/client-batches/{$withdrawn}/withdraw", []);
        // Eva's and Hana's ads together: waits for Vera until the step "signed" (09-06, 09-07).
        $this->s09Send($summer, [$jobs[0], $jobs[1]], self::S09_BATCHES['approved'], true, 'Eva\'s and Hana\'s summer ads for Slovakia, six in all. The lake ones are our favourites.');
        // Dora's: Vera asks for a change, Ada sends it to Edna ("With the editor").
        $editor = $this->s09Send($summer, [$jobs[2]], self::S09_BATCHES['editor'], true, null);
        $this->s09ChangesSent($editor, self::S09_CHANGES['editor']);
        // Zora's: the same, and Edna's new version is in, waiting for Ada ("New version to review"). Last: reachedAgain() looks for it.
        $version = $this->s09Send($summer, [$jobs[3]], self::S09_BATCHES['version'], true, null);
        $this->s09ChangesSent($version, self::S09_CHANGES['version']);
        $this->s09NewVersions(EditingJob::query()->withoutGlobalScopes()->where('ulid', $jobs[3])->firstOrFail());
    }

    /**
     * Copied from Pl73WalkSeeder::creatorUpTo('approved', ...), with the guide's creator() (the guide's domain, no town, no bio), Oatvane's
     * summer hooks in English only, and the client's yes recorded by the agency: in the wave (Slovakia), agreed by the client, script
     * approved, brief sent and confirmed, footage submitted and approved, the job taken by Edna from the open pool, her three ads
     * uploaded and sent, and approved by Ada.
     */
    private function s09ApprovedJob(Wave $wave, Campaign $campaign, string $local, string $name): EditingJob
    {
        $creator = $this->creator($local, $name);
        $this->request($this->admin, 'POST', "/api/v1/agencies/{$this->agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $creator->ulid, 'agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR']);
        app(WaveCreatorService::class)->add($this->brand, $wave, $this->admin, $this->market($wave), [$creator->ulid], null);
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
        $user = User::query()->findOrFail($creator->user_id);
        $this->request($user, 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept", []);
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();

        $yes = ClientActor::agency($this->admin, 'Vera said yes on a call.');
        app(ClientAnswerService::class)->creator($this->brand, $wave, $slot->ulid, 'approved', $yes);
        $script = app(ScriptService::class)->create($this->brand, $wave, $this->admin, $slot->ulid, SeedConcept::for($slot)->ulid);
        foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $i => $hook) {
            [$audio, $overlay] = self::S09_HOOKS[$i] ?? throw new RuntimeException('GuideWalkSeeder: a Summer script has more hooks than texts.');
            $texts = ['audio' => ['en' => $audio]] + ($overlay === null ? [] : ['overlay' => ['en' => $overlay]]);
            app(ScriptHookService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $hook->ulid, ['texts' => $texts], (int) $hook->revision);
        }
        app(ScriptService::class)->updateBrief($this->brand, $wave, $this->admin, $script->ulid, ['setting' => 'A balcony on a summer morning'], (int) WaveScript::withoutGlobalScopes()->whereKey($script->id)->firstOrFail()->brief_revision);
        $version = app(ScriptVersionService::class)->send($this->brand, $wave, $this->admin, $script->ulid);
        app(ClientAnswerService::class)->script($this->brand, $wave, $script->ulid, $version->number, 'approved', $yes);
        app(HandoffSendService::class)->send($this->brand, $wave, $this->agency, $this->admin, $slot->ulid, ['acknowledge_warnings' => true]);
        $this->flagOn();

        $this->request($user, 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/brief/acknowledge", []);
        $who = ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
        $this->fillFootage($who);
        app(FootageSubmitService::class)->submit($creator, $user, (string) $assignment->ulid, true);
        $this->flagOn();
        $this->p73->approveClips($wave, $this->admin, $who);
        $job = $this->p73->job($who);

        $this->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/claim", []);
        foreach ($this->p73->adIds($this->edna, $this->base, $job) as $adId) {
            $this->p73->upload($this->edna, $this->base, $adId, Pl73WalkSeeder::V1, 18_000);
        }
        $this->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/submit", []);
        foreach ($this->s09Ads($job) as $a) {
            $this->s09Approve($a);
        }
        $this->flagOn();

        return $job;
    }

    /**
     * Ada's Approve on one ad, as Pl73WalkSeeder::decide(), through this seeder's request() (client ad review on).
     *
     * @param  array{ad: string, version: string, state: string}  $a
     */
    private function s09Approve(array $a): void
    {
        $this->request($this->admin, 'POST', "{$this->base}/ads/{$a['ad']}/approve", ['version' => $a['version']]);
    }

    /**
     * As GuideWalkSeeder::send(), for one or more jobs (Summer's two-creator batch).
     *
     * @param  list<string>  $jobs
     */
    private function s09Send(Wave $wave, array $jobs, string $name, bool $downloads, ?string $note): string
    {
        $r = $this->request($this->admin, 'POST', "{$this->base}/waves/{$wave->ulid}/client-batches", [
            'name' => $name, 'jobs' => $jobs, 'downloads_enabled' => $downloads, 'note' => $note,
        ]);
        $this->flagOn();

        return (string) $r['data']['id'];
    }

    /** Vera asks for changes on the batch's first ad (with a note) and approves the others, submits; Ada sends the changes to Edna. */
    private function s09ChangesSent(string $batch, string $note): void
    {
        $vera = $this->vera();
        foreach ($this->items($batch) as $i => $item) {
            $this->decide($vera, $item, $i === 0 ? 'changes_requested' : 'approved', $i === 0 ? $note : null);
        }
        $this->s09Submit($vera, $batch);
        $id = ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $batch)->value('id');
        $submission = (string) ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $id)->orderByDesc('id')->value('ulid');
        $this->request($this->admin, 'POST', "{$this->base}/client-submissions/{$submission}/send-to-editor", ['notes' => []]);
    }

    /**
     * Edna's new version (the walk's second file, 20 s) of every ad of the job sent back to her, then Resubmit.
     *
     * @return list<string> the ads she made a new version of
     */
    private function s09NewVersions(EditingJob $job): array
    {
        $changed = [];
        foreach ($this->s09Ads($job) as $a) {
            if ($a['state'] === EditingAd::CHANGES_REQUESTED) {
                $this->p73->upload($this->edna, $this->base, $a['ad'], Pl73WalkSeeder::V2, 20_000);
                $changed[] = $a['ad'];
            }
        }
        if ($changed === []) {
            throw new RuntimeException('GuideWalkSeeder: no ad of job '.$job->ulid.' was sent back to the editor.');
        }
        $this->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/resubmit", []);
        $this->flagOn();

        return $changed;
    }

    /**
     * The job's ads as the review page reads them (as Pl73WalkSeeder::current(), with each ad's state).
     *
     * @return list<array{ad: string, version: string, state: string}>
     */
    private function s09Ads(EditingJob $job): array
    {
        $page = $this->request($this->admin, 'GET', "{$this->base}/jobs/{$job->ulid}/ads", []);
        $out = [];
        foreach ((array) ($page['data']['ads'] ?? []) as $a) {
            $out[] = ['ad' => (string) $a['id'], 'version' => (string) ($a['current_version'] ?? ''), 'state' => (string) $a['state']];
        }

        return $out;
    }

    /** Copied from Pl8WalkSeeder::submit(): the portal's Submit, as the person, after the same wall. */
    private function s09Submit(ClientPerson $p, string $batch): void
    {
        $this->asPortal();
        $b = ClientAdWall::batch($p, $batch) ?? throw new RuntimeException('GuideWalkSeeder: the portal cannot see batch '.$batch.'.');
        app(ClientAdSubmit::class)->submit($p, $b, (int) $b->send_count, (string) Str::uuid());
        $this->flagOn();
    }

    /** The example's batch, "Mira · first look". */
    private function s09Spring(): ClientAdBatch
    {
        return ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $this->theWave()->id)->where('name', self::BATCH)->firstOrFail();
    }

    /** The ulid of one of Summer's batches, by what it shows (S09_BATCHES). */
    private function s09SummerBatch(string $what): string
    {
        $summer = Wave::query()->withoutGlobalScopes()->where('brand_id', $this->brand->id)->where('name', self::SUMMER)->firstOrFail();

        return (string) ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $summer->id)->where('name', self::S09_BATCHES[$what])->value('ulid');
    }

    /**
     * Whether the example has reached the step "feedback": Vera has submitted her review of the example's batch.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedFeedback(array $ids): bool
    {
        return $ids['batch'] !== null && ClientAdSubmission::query()->withoutGlobalScopes()
            ->where('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ids['batch'])->value('id'))->exists();
    }

    /**
     * Whether the example has reached the step "rework": Ada has sent Vera's changes to the editor.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedRework(array $ids): bool
    {
        return $ids['batch'] !== null && ClientAdSubmission::query()->withoutGlobalScopes()
            ->where('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ids['batch'])->value('id'))->whereNotNull('forwarded_at')->exists();
    }

    /**
     * Whether the example has reached the step "again": the step's last write, Edna's new version on Summer's batch "Zora · first look",
     * is in (its job waits for the agency's review).
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedAgain(array $ids): bool
    {
        if ($ids['s09_version'] === null) {
            return false;
        }
        $jobs = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ids['s09_version'])->value('id'))
            ->pluck('job_id')->unique()->all();

        return EditingJob::query()->withoutGlobalScopes()->whereIn('id', $jobs)->where('state', EditingJob::IN_REVIEW)->exists();
    }

    /**
     * Whether the example has reached the step "signed": Vera has submitted her review of the example's batch's second sending.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedSigned(array $ids): bool
    {
        return $ids['batch'] !== null && ClientAdSubmission::query()->withoutGlobalScopes()
            ->where('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ids['batch'])->value('id'))->where('send_number', '>=', 2)->exists();
    }

    /**
     * The ids stage 09's pictures need beyond GuideWalkSeeder::ids(), by name (null where the example has not got there): the third ad
     * of the example's batch as first sent (09-10), and Summer's four batches (09-01, 09-07).
     *
     * @return array<string, string|null>
     */
    private static function ids09(?Wave $wave, ?WaveCreator $slot): array
    {
        $spring = $wave === null ? null : ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('name', self::BATCH)->first();
        $third = $spring === null ? null : ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $spring->id)->where('send_number', 1)
            ->orderBy('id')->skip(2)->value('ulid');
        $summer = $wave === null ? null : Wave::query()->withoutGlobalScopes()->where('brand_id', $wave->brand_id)->where('name', self::SUMMER)->first();
        $out = ['s09_item_c' => $third === null ? null : (string) $third];
        foreach (self::S09_BATCHES as $what => $name) {
            $ulid = $summer === null ? null : ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $summer->id)->where('name', $name)->value('ulid');
            $out['s09_'.$what] = $ulid === null ? null : (string) $ulid;
        }

        return $out;
    }
}
