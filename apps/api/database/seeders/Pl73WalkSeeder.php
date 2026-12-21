<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\HandoffBrief;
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
use App\Modules\Waves\Models\WaveMarket;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedConcept;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-7.3 walk data, on top of the PL-7.2 walk (which it runs first). Throwaway databases only: it refuses "catalyst" and
 * "catalyst_demo" and any environment but local and testing. Every review state is made by the product's own calls: real requests
 * through the application kernel as the person who would make them (uploads go to the real store through the links the API gives),
 * or the services those requests call. Setting up the second wave uses the same factories the earlier walks use for a wave and its
 * campaign; everything after that is product calls.
 *
 * What the walk finds (agency A, Bolt Food). Reviewers: the walk admin and Max (manager). Editors: Edna and Eli.
 * "Scripts Wave 1":
 * - FILIP (Edna): submitted, IN REVIEW, NO COMMENT yet.
 * - EMIL (Eli): IN REVIEW with COMMENTS at several moments by TWO REVIEWERS (the admin and Max); two of them carry a DRAWING.
 * - HANA (Edna): CHANGES REQUESTED, round 1 OPEN: ad 1 APPROVED, ads 2 and 3 SENT BACK (ad 2 with a note, ad 3 with no note and a
 *   comment); Edna TICKED ad 2's comment done.
 * - DANA (Eli): RESUBMITTED with V2 on ad 1 (round 1); ads 2 and 3 had been APPROVED; then hook C's WORDS CHANGED ("Send update"), so ad 3 is
 *   back in review with the reason (Pedram's ruling of 2026-12-09); ad 2 stays approved.
 * - NORA: two jobs on hold (the PL-7.1 walk), untouched.
 * "Review Wave 2" (a second wave of Bolt Food): one creator, WANDA, whose job (Edna) is FULLY APPROVED: every ad of the wave is
 * approved, so its deliverables say "Ready for the client: Yes".
 *
 * Videos: the 18-second portrait file of the PL-7.2 walk, and a 20-second portrait file for every V2 (`walk-media/`, see its README).
 * FLAGS: the earlier walks' flags stay ON (this database only). The password is NOT in this file: `walk:seed-pl73 {password}`.
 * Undo with {@see Pl73WalkCleanupSeeder}.
 */
final class Pl73WalkSeeder extends Seeder
{
    public const string V1 = 'pl72-ad-portrait-18s.mp4';

    public const string V2 = 'pl73-ad-portrait-v2-20s.mp4';

    public const string WAVE_2 = 'Review Wave 2';

    public const string WANDA = 'wanda';

    /** How far {@see creatorUpTo()} takes a creator, in order. */
    public const array STAGES = ['added', 'agreed', 'scripted', 'briefed', 'confirmed', 'submitted', 'footage', 'claimed', 'review', 'approved'];

    /** Set by the command for one run; never stored. */
    public static ?string $password = null;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl73WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl73WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        Pl72WalkSeeder::$password = self::$password;
        try {
            $this->call(Pl72WalkSeeder::class);
        } finally {
            Pl72WalkSeeder::$password = null;
        }
        $this->flagsOn();
        if (DB::table('editing_comments')->exists()) {
            $this->say('PL-7.3 walk data is already there.');

            return;
        }

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $max = User::query()->where('email', Pl32WalkSeeder::MANAGER_EMAIL)->firstOrFail();
        $edna = User::query()->where('email', Pl71WalkSeeder::EDNA)->firstOrFail();
        $eli = User::query()->where('email', Pl71WalkSeeder::ELI)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $base = "/api/v1/agencies/{$agency->ulid}/editing";

        // FILIP (Edna; V1 on every ad, V2 on ad 1 from the PL-7.2 walk): submitted, nothing said yet.
        $filip = $this->job($this->who($wave, 'filip'));
        $this->request($edna, 'POST', "{$base}/jobs/{$filip->ulid}/submit");

        // EMIL (Eli; submitted in the PL-7.2 walk): comments at several moments by two reviewers, two with a drawing.
        $emil = $this->current($eli, $base, $this->job($this->who($wave, 'emil')));
        $dark = $this->comment($admin, $base, $emil[0], 2_000, 'The first second is dark: lift the exposure a little.', $this->rect('yellow', [0.08, 0.06], [0.92, 0.32]));
        // PL-7.3 walk C1: replies from both sides under the first comment, four of them, so the thread folds past three.
        $this->reply($eli, $base, $dark, 'The source clip is dark too. Is a lift of half a stop enough?');
        $this->reply($admin, $base, $dark, 'Half a stop is fine. Keep the skin tones natural.');
        $this->reply($eli, $base, $dark, 'Done in my next cut.');
        $this->reply($max, $base, $dark, 'Thanks, Eli.');
        $this->comment($admin, $base, $emil[0], 7_500, 'Hold on the bag a moment longer here.', null);
        $this->comment($max, $base, $emil[0], 12_300, 'The logo should sit here, clear of the subtitles.', $this->arrow('red', [0.2, 0.8], [0.62, 0.55]));
        $this->comment($max, $base, $emil[1], 4_200, 'Subtitles run over the edge on this line.', null);

        // HANA (Edna; nothing uploaded yet): V1 on every ad, submitted; ad 1 approved, ad 2 sent back with a note and a comment, ad 3
        // sent back with no note (it has a comment); Edna ticks ad 2's comment done.
        $hanaJob = $this->job($this->who($wave, 'hana'));
        foreach ($this->adIds($edna, $base, $hanaJob) as $adId) {
            $this->upload($edna, $base, $adId, self::V1, 18_000);
        }
        $this->request($edna, 'POST', "{$base}/jobs/{$hanaJob->ulid}/submit");
        $hana = $this->current($edna, $base, $hanaJob);
        $tick = $this->comment($admin, $base, $hana[1], 3_200, 'The logo is too small in this shot.', $this->rect('green', [0.6, 0.05], [0.95, 0.2]));
        $this->comment($max, $base, $hana[2], 9_800, 'Cut this pause: go straight to the price.', null);
        $this->decide($admin, $base, $hana[0], 'approve');
        $this->decide($admin, $base, $hana[1], 'changes', 'Make the logo bigger and keep it on screen to the end.');
        $this->decide($max, $base, $hana[2], 'changes', null);
        $this->request($edna, 'POST', "{$base}/comments/{$tick}/done");
        // PL-7.3 walk C1: Edna asks under the logo comment while the round is open; Max answers.
        $this->reply($edna, $base, $tick, 'Bigger as in the end card, or a little bigger than now?');
        $this->reply($max, $base, $tick, 'As big as on the end card.');

        // DANA (Eli; V1 on ad 1 with hook A changed, from the PL-7.2 walk): V1 on ads 2 and 3, submitted; ads 2 and 3 approved, ad 1
        // sent back; V2 on ad 1 and resubmitted. Then hook C's words change: the approved ad 3 goes back to review with the reason.
        $danaWho = $this->who($wave, 'dana');
        $danaJob = $this->job($danaWho);
        $danaAds = $this->adIds($eli, $base, $danaJob);
        $this->upload($eli, $base, $danaAds[1], self::V1, 18_000);
        $this->upload($eli, $base, $danaAds[2], self::V1, 18_000);
        $this->request($eli, 'POST', "{$base}/jobs/{$danaJob->ulid}/submit");
        $dana = $this->current($eli, $base, $danaJob);
        // Walk C2: a drawing on V1, so the folded "Comments from V1" on V2 shows it as a ghost.
        $this->comment($admin, $base, $dana[0], 1_500, 'Open on the new line of the hook, not the old one.', $this->rect('red', [0.1, 0.62], [0.9, 0.82]));
        $this->decide($admin, $base, $dana[1], 'approve');
        $this->decide($admin, $base, $dana[2], 'approve');
        $this->decide($admin, $base, $dana[0], 'changes', 'Re-cut the opening to the new words of hook A.');
        $this->upload($eli, $base, $danaAds[0], self::V2, 20_000);
        $this->request($eli, 'POST', "{$base}/jobs/{$danaJob->ulid}/resubmit");
        $this->changeHook($brand, $wave, $admin, $danaWho['slot'], 2);   // positions count from 0: hook C, ad 3
        app(HandoffSendService::class)->update($brand, $wave, $agency, $admin, $danaWho['slot']->ulid);
        $this->flagsOn();
        $this->adIds($eli, $base, $danaJob);   // the ads are brought in line with the new script on read

        // "Review Wave 2": one creator, her job fully approved, so every ad of the wave is approved.
        $this->fullyApprovedWave($agency, $brand, $admin, $edna, $base);

        $this->say('PL-7.3 walk data: Filip in review, no comment; Emil in review with four comments (two reviewers, two drawings); Hana changes requested (ad 1 approved, ads 2 and 3 sent back, one comment ticked); Dana resubmitted with V2, approved ad 3 back in review after its hook changed; "Review Wave 2" fully approved (Wanda).');
    }

    /**
     * A wave of the brand with one creator whose job (Edna) is fully approved by the agency. PL-8 walk: the PL-8 seeder calls this once
     * per walk state, each with its own wave, creator and campaign name; the defaults are "Review Wave 2" and Wanda.
     *
     * @return array{wave: Wave, job: EditingJob, slot: WaveCreator, script: WaveScript, creator: Creator}
     */
    public function fullyApprovedWave(Agency $agency, Brand $brand, User $admin, User $edna, string $base, string $waveName = self::WAVE_2, string $local = self::WANDA, string $name = 'Wanda Approved', string $campaignName = 'Bolt Food review walk'): array
    {
        ['campaign' => $campaign, 'wave' => $wave] = $this->emptyWave($agency, $brand, $admin, $base, $waveName, $campaignName);

        return $this->approvedCreator($agency, $brand, $admin, $edna, $base, $campaign, $wave, $local, $name);
    }

    /**
     * A new wave of the brand with its own campaign, its spec and its script languages, and no creator yet (PL-8X: the Progress walk
     * puts creators in it at different points).
     *
     * @param  array{name: string, code: string, languages: list<string>}  $market
     * @return array{campaign: Campaign, wave: Wave}
     */
    public function emptyWave(Agency $agency, Brand $brand, User $admin, string $base, string $waveName, string $campaignName, array $market = ['name' => 'Slovakia', 'code' => 'SK', 'languages' => ['sk', 'hu']]): array
    {
        $campaign = Campaign::factory()->active()->create([
            'agency_id' => $agency->id, 'brand_id' => $brand->id, 'created_by_user_id' => $admin->id, 'name' => $campaignName,
        ]);
        $wave = Wave::factory()->forBrand($agency->id, $brand->id)->linkedTo($campaign->id)
            ->withMarkets([['name' => $market['name'], 'code' => $market['code'], 'countries' => [$market['code']]]])
            ->create(['name' => $waveName, 'go_live_on' => CarbonImmutable::today()->addDays(70)->toDateString(), 'created_by_user_id' => $admin->id]);
        $this->flagsOn();
        $spec = $this->request($admin, 'GET', "{$base}/waves/{$wave->ulid}/settings");
        $this->request($admin, 'PUT', "{$base}/waves/{$wave->ulid}/settings", [
            'aspect_ratios' => ['9:16'], 'min_seconds' => 15, 'max_seconds' => 30, 'subtitles' => null, 'placement' => null, 'end_card' => null,
            'edits_due_days_before_go_live' => 7, 'revision' => (int) ($spec['data']['revision'] ?? 0),
        ]);

        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $market['code'])->value('ulid');
        // The market writes Slovak and Hungarian, as Scripts Wave 1's does (the admin's own call).
        $this->request($admin, 'PUT', "/api/v1/agencies/{$agency->ulid}/brands/{$brand->ulid}/waves/{$wave->ulid}/strategy/markets/{$sk}/script-languages", ['languages' => $market['languages']]);

        return ['campaign' => $campaign, 'wave' => $wave];
    }

    /**
     * One more creator of that wave (market SK), brief to approved ads. The PL-8 walk calls it for a wave with two approved jobs.
     *
     * @return array{wave: Wave, job: EditingJob, slot: WaveCreator, script: WaveScript, creator: Creator}
     */
    public function approvedCreator(Agency $agency, Brand $brand, User $admin, User $edna, string $base, Campaign $campaign, Wave $wave, string $local, string $name): array
    {
        $c = $this->creatorUpTo('approved', $agency, $brand, $admin, $edna, $base, $campaign, $wave, $local, $name);
        if ($c['job'] === null || $c['script'] === null) {
            throw new RuntimeException('Pl73WalkSeeder: an approved creator has a script and a job.');
        }

        return ['wave' => $wave, 'job' => $c['job'], 'slot' => $c['slot'], 'script' => $c['script'], 'creator' => $c['creator']];
    }

    /**
     * One more creator of the wave (market SK), by the product's own calls as far as the named stage (PL-8X walk): in the wave, agreed
     * by the client, script approved, brief sent, brief confirmed, footage submitted, footage approved, job claimed by the editor, ads
     * in review, ads approved.
     *
     * @return array{wave: Wave, job: EditingJob|null, slot: WaveCreator, script: WaveScript|null, creator: Creator, user: User, assignment: string}
     */
    public function creatorUpTo(string $stage, Agency $agency, Brand $brand, User $admin, User $edna, string $base, Campaign $campaign, Wave $wave, string $local, string $name, string $country = 'SK'): array
    {
        $to = array_search($stage, self::STAGES, true);
        if ($to === false) {
            throw new RuntimeException("Pl73WalkSeeder: no stage \"{$stage}\".");
        }
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $country)->value('ulid');
        $creator = (new Pl32WalkSeeder)->creator($agency, $admin, $local, $name, $country, ['lifestyle']);
        $this->flagsOn();
        $this->request($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $creator->ulid, 'agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR']);
        app(WaveCreatorService::class)->add($brand, $wave, $admin, $sk, [$creator->ulid], null);
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
        $user = User::query()->findOrFail($creator->user_id);
        $this->request($user, 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept");
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
        $c = ['wave' => $wave, 'job' => null, 'slot' => $slot, 'script' => null, 'creator' => $creator, 'user' => $user, 'assignment' => (string) $assignment->ulid];
        if ($to < 1) {
            return $c;
        }
        $yes = ClientActor::agency($admin, 'The client said yes by phone (walk data).');
        app(ClientAnswerService::class)->creator($brand, $wave, $slot->ulid, 'approved', $yes);
        if ($to < 2) {
            return $c;
        }
        $script = app(ScriptService::class)->create($brand, $wave, $admin, $slot->ulid, SeedConcept::for($slot)->ulid);
        foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $hook) {
            $texts = ['audio' => [
                'en' => 'Free delivery on your first order (hook '.$hook->position.')', 'sk' => 'Doprava zadarmo pri prvej objednávke ('.$hook->position.')', 'hu' => 'Ingyenes szállítás ('.$hook->position.')',
            ]];
            if ((int) $hook->position === 0) {
                // PL-8 R.5.22: one walk script carries on-screen hook words, so the client's Script tab shows them in a browser.
                $texts['overlay'] = ['en' => 'First order free', 'sk' => 'Prvá objednávka zadarmo', 'hu' => 'Első rendelés ingyen'];
            }
            app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => $texts], (int) $hook->revision);
        }
        app(ScriptService::class)->updateBrief($brand, $wave, $admin, $script->ulid, ['setting' => 'A flat at dinner time, warm light'], WaveScript::withoutGlobalScopes()->whereKey($script->id)->firstOrFail()->brief_revision);
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', $yes);
        $c['script'] = $script;
        if ($to < 3) {
            return $c;
        }
        app(HandoffSendService::class)->send($brand, $wave, $agency, $admin, $slot->ulid, ['acknowledge_warnings' => true]);
        $this->flagsOn();
        if ($to < 4) {
            return $c;
        }

        // Wanda reads the brief and confirms it (her app's own call), which opens her footage slots.
        $this->request($user, 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/brief/acknowledge");
        if ($to < 5) {
            return $c;
        }
        $who = ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
        $this->fillFootage($who);
        app(FootageSubmitService::class)->submit($creator, $user, (string) $assignment->ulid, true);
        $this->flagsOn();
        if ($to < 6) {
            return $c;
        }
        $this->approveClips($wave, $admin, $who);

        $job = $c['job'] = $this->job($who);
        if ($to < 7) {
            return $c;
        }
        $this->request($edna, 'POST', "{$base}/jobs/{$job->ulid}/claim");
        if ($to < 8) {
            return $c;
        }
        foreach ($this->adIds($edna, $base, $job) as $adId) {
            $this->upload($edna, $base, $adId, self::V1, 18_000);
        }
        $this->request($edna, 'POST', "{$base}/jobs/{$job->ulid}/submit");
        if ($to < 9) {
            return $c;
        }
        foreach ($this->current($edna, $base, $job) as $ad) {
            $this->decide($admin, $base, $ad, 'approve');
        }

        return $c;
    }

    /**
     * The agency approves every clip of the creator that waits for its review.
     *
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string, ...}  $who
     */
    public function approveClips(Wave $wave, User $admin, array $who): void
    {
        foreach ($this->clips($wave, $who, 'uploaded') as $file) {
            app(FootageReviewService::class)->approve($wave, $admin, $who['slot']->ulid, $file['clip']['id']);
            $this->flagsOn();
        }
        // Staging walk, part 4: the new jobs are held; the admin releases them to the pool, as "Release all" does.
        $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $who['slot']->id)->firstOrFail();
        $jobs = EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->pluck('ulid')->all();
        $agency = Agency::query()->withoutGlobalScopes()->findOrFail($wave->agency_id);
        $this->request($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/editing/waves/{$wave->ulid}/release", ['jobs' => $jobs]);
    }

    /**
     * The job's ads with their current version, in order.
     *
     * @return list<array{ad: string, version: string}>
     */
    public function current(User $editor, string $base, EditingJob $job): array
    {
        $page = $this->request($editor, 'GET', "{$base}/jobs/{$job->ulid}/ads");
        $out = [];
        foreach ((array) ($page['data']['ads'] ?? []) as $a) {
            if (($a['current_version'] ?? null) === null) {
                throw new RuntimeException('Pl73WalkSeeder: ad '.$a['id'].' of job '.$job->ulid.' has no version.');
            }
            $out[] = ['ad' => (string) $a['id'], 'version' => (string) $a['current_version']];
        }

        return $out;
    }

    /** @return list<string> */
    public function adIds(User $editor, string $base, EditingJob $job): array
    {
        $page = $this->request($editor, 'GET', "{$base}/jobs/{$job->ulid}/ads");
        $ads = array_values(array_map(static fn (array $a): string => (string) $a['id'], (array) ($page['data']['ads'] ?? [])));
        if (count($ads) !== 3) {
            throw new RuntimeException('Pl73WalkSeeder: expected three ads on job '.$job->ulid.', found '.count($ads).'.');
        }

        return $ads;
    }

    /**
     * @param  array{ad: string, version: string}  $ad
     * @param  array<string, mixed>|null  $drawing
     * @return string the comment's id
     */
    public function comment(User $reviewer, string $base, array $ad, int $atMs, string $body, ?array $drawing): string
    {
        $r = $this->request($reviewer, 'POST', "{$base}/versions/{$ad['version']}/comments", [
            'at_ms' => $atMs, 'body' => $body, 'drawing' => $drawing, 'request_id' => (string) Str::uuid(),
        ]);

        return (string) $r['data']['id'];
    }

    /** PL-7.3 walk C1: a reply under a time-pinned comment, through the real route. */
    public function reply(User $author, string $base, string $commentUlid, string $body): void
    {
        $this->request($author, 'POST', "{$base}/comments/{$commentUlid}/replies", ['body' => $body, 'request_id' => (string) Str::uuid()]);
    }

    /** @param  array{ad: string, version: string}  $ad */
    public function decide(User $reviewer, string $base, array $ad, string $what, ?string $note = null): void
    {
        $payload = ['version' => $ad['version']] + ($what === 'changes' ? ['note' => $note] : []);
        $this->request($reviewer, 'POST', "{$base}/ads/{$ad['ad']}/{$what}", $payload);
    }

    /**
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     * @return array<string, mixed>
     */
    public function rect(string $color, array $from, array $to): array
    {
        return ['v' => 1, 'shapes' => [['type' => 'rect', 'color' => $color, 'width' => 2, 'points' => [$from, $to]]]];
    }

    /** One version of an ad, the way the browser sends it: start, the parts straight to the store, complete; then its thumbnail. */
    public function upload(User $editor, string $base, string $adId, string $file, int $ms): void
    {
        $bytes = (string) file_get_contents(__DIR__.'/walk-media/'.$file);
        $start = $this->request($editor, 'POST', "{$base}/ads/{$adId}/uploads", ['size' => strlen($bytes), 'filename' => $file, 'mime' => 'video/mp4', 'last_modified' => null]);
        $upload = (string) $start['data']['upload'];
        $partBytes = (int) $start['data']['part_bytes'];
        $parts = $this->request($editor, 'POST', "{$base}/ad-uploads/{$upload}/parts", ['parts' => range(1, (int) $start['data']['part_count'])]);
        foreach ($parts['data']['parts'] as $part) {
            $r = Http::withBody(substr($bytes, ((int) $part['number'] - 1) * $partBytes, (int) $part['bytes']), 'application/octet-stream')->put((string) $part['url']);
            if (! $r->successful()) {
                throw new RuntimeException('Pl73WalkSeeder: the store refused a part ('.$r->status().'). Is the store running?');
            }
        }
        $done = $this->request($editor, 'POST', "{$base}/ad-uploads/{$upload}/complete", ['reported_width' => 180, 'reported_height' => 320, 'reported_duration_ms' => $ms]);
        $version = (string) $done['data']['id'];
        $jpeg = $this->jpeg($file === self::V2);
        $t = $this->request($editor, 'POST', "{$base}/versions/{$version}/thumbnail", ['size' => strlen($jpeg)]);
        $r = Http::withBody($jpeg, 'image/jpeg')->put((string) $t['data']['url']);
        if (! $r->successful()) {
            throw new RuntimeException('Pl73WalkSeeder: the store refused a thumbnail ('.$r->status().').');
        }
        $this->request($editor, 'POST', "{$base}/versions/{$version}/thumbnail/complete");
    }

    /** The words of one hook change and the client approves the new version (the step before "Send update"). */
    public function changeHook(Brand $brand, Wave $wave, User $admin, WaveCreator $slot, int $position): void
    {
        $script = WaveScript::withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        $hook = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->where('position', $position)->firstOrFail();
        app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => [
            'en' => 'Hot lunch at your desk in eight minutes (walk 7.3)', 'sk' => 'Teplý obed na stole za osem minút', 'hu' => 'Meleg ebéd nyolc perc alatt (walk 7.3)',
        ]]], (int) $hook->revision);
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));
        $this->flagsOn();
    }

    /** @return array{user: User, creator: Creator, slot: WaveCreator, assignment: string} */
    public function who(Wave $wave, string $local): array
    {
        $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
        $creator = Creator::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $wave->campaign_id)->where('creator_id', $creator->id)->firstOrFail();

        return ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    public function job(array $c): EditingJob
    {
        $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $c['slot']->id)->firstOrFail();

        return EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->orderBy('id')->firstOrFail();
    }

    /**
     * One real request through the application kernel, as the given user.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function request(User $user, string $method, string $uri, array $payload = []): array
    {
        $this->flagsOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $payload === [] ? null : (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl73WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagsOn();
        $body = json_decode((string) $response->getContent(), true);

        return is_array($body) ? $body : [];
    }

    public function flagsOn(): void
    {
        Feature::flushCache();
        foreach ([...Pl6x2WalkSeeder::FLAGS, EditingEnabled::NAME, MemberRemovalEnabled::NAME] as $flag) {
            Feature::activate($flag);
        }
    }

    /**
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     * @return array<string, mixed>
     */
    private function arrow(string $color, array $from, array $to): array
    {
        return ['v' => 1, 'shapes' => [
            ['type' => 'arrow', 'color' => $color, 'width' => 3, 'points' => [$from, $to]],
            ['type' => 'ellipse', 'color' => $color, 'width' => 2, 'points' => [[0.55, 0.48], [0.75, 0.62]]],
        ]];
    }

    /** A real 180x320 JPEG (a coloured card with a band), as the browser would capture it; V2 in other colours. */
    private function jpeg(bool $second): string
    {
        $img = imagecreatetruecolor(180, 320);
        if ($img === false) {
            throw new RuntimeException('Pl73WalkSeeder: GD could not make a picture.');
        }
        imagefill($img, 0, 0, $second ? (int) imagecolorallocate($img, 76, 141, 255) : (int) imagecolorallocate($img, 62, 207, 158));
        imagefilledrectangle($img, 0, 106, 180, 160, $second ? (int) imagecolorallocate($img, 242, 211, 91) : (int) imagecolorallocate($img, 139, 108, 255));
        ob_start();
        imagejpeg($img, null, 80);

        return (string) ob_get_clean();
    }

    /**
     * The creator's empty required footage slots, each given a small walk clip by the creator app's own calls (as the PL-7.2 walk).
     *
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c
     */
    private function fillFootage(array $c): void
    {
        $svc = app(FootageCreatorService::class);
        $files = ['pl63-clip-a.mp4', 'pl63-clip-b.mp4', 'pl63-clip-c.mov'];
        foreach ($svc->view($c['creator'], $c['assignment'])['slots'] as $i => $slot) {
            if ($slot['required'] !== true || $slot['state'] !== 'empty') {
                continue;
            }
            $file = $files[$i % 3];
            $path = __DIR__.'/walk-media/'.$file;
            $bytes = (string) file_get_contents($path);
            $mime = str_ends_with($file, '.mov') ? 'video/quicktime' : 'video/mp4';
            $start = $svc->start($c['creator'], $c['user'], $c['assignment'], $slot['id'], ['size' => strlen($bytes), 'filename' => $file, 'mime' => $mime, 'last_modified' => (int) filemtime($path) * 1000]);
            foreach ($svc->signParts($c['creator'], $c['assignment'], $start['clip'], range(1, (int) $start['part_count']))['parts'] as $part) {
                $r = Http::withBody(substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']), 'application/octet-stream')->put($part['url']);
                if (! $r->successful()) {
                    throw new RuntimeException('Pl73WalkSeeder: the store refused a clip part ('.$r->status().').');
                }
            }
            $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
            $this->flagsOn();
        }
    }

    /**
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string, ...}  $c
     * @return list<array<string, mixed>>
     */
    private function clips(Wave $wave, array $c, string $state): array
    {
        $files = [];
        foreach (app(FootageReviewService::class)->view($wave, $c['slot']->ulid)['slots'] as $block) {
            foreach (['video', 'voice'] as $lane) {
                if (($block[$lane]['clip'] ?? null) !== null && $block[$lane]['state'] === $state) {
                    $files[] = $block[$lane];
                }
            }
        }

        return $files;
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
