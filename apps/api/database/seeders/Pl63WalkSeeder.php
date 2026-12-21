<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Enums\MessageKind;
use App\Modules\Messaging\Enums\MessageSenderRole;
use App\Modules\Messaging\Services\RelationshipMessageService;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptLineService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Features\WavesEnabled;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Closure;
use Database\Seeders\Support\SeedConcept;
use Database\Seeders\Support\WalkBytes;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-6.3 walk data, on top of the PL-6.2 walk (which it runs first). Throwaway databases only: it refuses the databases named "catalyst"
 * and "catalyst_demo" and any environment but local and testing. Every state is made by the product's own code: the creator's own
 * upload calls (start, part links, the part sent to the real store, finish), her submit, and the agency's approve, re-film and
 * "Send update". The videos are three small REAL files in `database/seeders/walk-media/` (two MP4 and one MOV, two seconds each, a
 * synthetic test picture and a sine tone made with ffmpeg: nothing copied from anywhere, nothing of a person); see the README there.
 *
 * What the walk finds in "Scripts Wave 1" (brand Bolt Food, agency A):
 * - Oskar: the brief was sent; NOT read ("I have read it" waits) and NOTHING uploaded.
 * - Nora: TWO approved scripts (the second with two lines and one B-roll shot each); read; every hook and line has a clip; the B-roll is
 *   empty and she has not submitted, so Submit shows the warning.
 * Everybody else who uploads has read the brief first (the server refuses a clip before that).
 * - Emil: HALF uploaded (one clip of the hooks), not submitted.
 * - Filip: SUBMITTED (every hook has a clip, and a voice take beside the first video: one block, two files; the agency has not looked yet).
 * - Zuzana: RE-FILM ASKED (submitted; the agency asked for the first clip again with a note; she has not re-filmed yet).
 * - Hana: APPROVED (brief sent now, footage submitted, every clip approved by the agency).
 * - Dana: a BRIEF UPDATE AFTER CLIPS (she submitted; then "Send update" went out with new words: her hooks are marked "changed").
 * Ivana (not sent) and Peter (declined) are as in the PL-6.2 walk. Undo with {@see Pl63WalkCleanupSeeder}.
 */
final class Pl63WalkSeeder extends Seeder
{
    /** Tests replace how a part reaches the store: `fn (string $url, string $bytes): void`. The walk sends a real HTTP PUT. */
    public static ?Closure $putPart = null;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl63WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl63WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $this->call(Pl62WalkSeeder::class);

        if (DB::table('footage_submissions')->exists()) {
            $this->say('PL-6.3 walk data is already there.');

            return;
        }

        $this->flagsOn();
        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();

        $who = function (string $local) use ($wave, $campaign): array {
            $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
            $creator = Creator::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
            $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
            $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();

            return ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
        };

        // Hana is the one who was not sent the brief by the PL-6.2 walk: it goes now, so the approved footage has a brief to belong to.
        app(HandoffSendService::class)->send($brand, $wave, $agency, $admin, $who('hana')['slot']->ulid, ['acknowledge_warnings' => true]);
        $this->flagsOn();

        // The creator with TWO approved scripts (the second has lines and B-roll): all required clips in, B-roll still empty, not submitted.
        $nora = $this->twoScripts($agency, $brand, $wave, $campaign, $admin);
        $this->ack($nora);
        $this->fill($nora);

        $this->ack($who('emil'));
        $this->ack($who('filip'));
        $this->ack($who('zuzana'));
        $this->ack($who('hana'));
        $this->ack($who('dana'));
        // Oskar's brief stays unacknowledged: the page shows "I have read it" and the upload slots closed.

        $emil = $who('emil');
        $this->upload($emil, 0, 'pl63-clip-a.mp4');

        $filip = $who('filip');
        $this->fill($filip);
        $this->voiceBesideFirstVideo($filip);
        $this->submit($filip);

        $zuzana = $who('zuzana');
        $this->fill($zuzana);
        $this->submit($zuzana);
        $first = $this->review($wave, $admin, $zuzana)[0];
        app(FootageReviewService::class)->refilm($wave, $admin, $zuzana['slot']->ulid, $first['clip']['id'], 'Please film it again with more daylight, and hold the delivery bag in frame.');

        $hana = $who('hana');
        $this->fill($hana);
        $this->submit($hana);
        foreach ($this->review($wave, $admin, $hana) as $slot) {
            app(FootageReviewService::class)->approve($wave, $admin, $hana['slot']->ulid, $slot['clip']['id']);
        }

        // Dana: clips, submitted; then the update (a new approved script version already waits since the PL-6.2 walk) goes out.
        $dana = $who('dana');
        $this->fill($dana);
        $this->submit($dana);
        app(HandoffSendService::class)->update($brand, $wave, $agency, $admin, $dana['slot']->ulid);

        // Astrid (accepted, not told): the agency has written to her in the DIRECT conversation, so the Messages list shows that last message
        // with the "Not told yet" line under it (carry-over 109).
        $astrid = Creator::query()->withoutGlobalScopes()->where('user_id', User::query()->where('email', 'astrid'.Pl32WalkSeeder::DOMAIN)->value('id'))->firstOrFail();
        $direct = app(RelationshipMessageService::class);
        $direct->sendHumanMessage($direct->provisionForPair($agency, $astrid), $admin, MessageSenderRole::AgencyUser, MessageKind::Text, 'Hi Astrid, are you free in the second half of December? We may have a job for you.');

        $this->say('PL-6.3 walk data: Oskar nothing uploaded and not acknowledged; Nora two approved scripts (lines, B-roll empty); Emil half uploaded; Filip submitted; Zuzana re-film asked; Hana approved; Dana clips then a brief update (hooks marked changed). Every account uses the walk password.');
    }

    /** The creator has read the brief ("I have read it"). @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function ack(array $c): void
    {
        HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $c['slot']->id)->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
    }

    /**
     * Nora: invited, accepted, approved, TWO approved scripts (the second with two lines, each with a B-roll shot), the brief sent.
     *
     * @return array{user: User, creator: Creator, slot: WaveCreator, assignment: string}
     */
    private function twoScripts(Agency $agency, Brand $brand, Wave $wave, Campaign $campaign, User $admin): array
    {
        $legacy = new Pl32WalkSeeder;
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        $creator = $legacy->creator($agency, $admin, 'nora', 'Nora Two-Scripts', 'SK', ['lifestyle']);
        $this->flagsOn();
        $offer = ['agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR'];
        $this->call_($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $creator->ulid] + $offer);
        app(WaveCreatorService::class)->add($brand, $wave, $admin, $sk, [$creator->ulid], null);
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
        $user = User::query()->findOrFail($creator->user_id);
        $this->call_($user, 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept");
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
        app(ClientAnswerService::class)->creator($brand, $wave, $slot->ulid, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));

        foreach ([1, 2] as $n) {
            $script = app(ScriptService::class)->create($brand, $wave, $admin, $slot->ulid, SeedConcept::for($slot)->ulid);
            foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $hook) {
                $texts = ['en' => "Script {$n}: lunch for the whole floor", 'sk' => "Skript {$n}: obed pre celé poschodie", 'hu' => "Szkript {$n}: ebéd az egész emeletnek"];
                app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => $texts]], (int) $hook->revision);
            }
            if ($n === 2) {
                $lines = app(ScriptLineService::class);
                foreach ([1, 2] as $i) {
                    $lines->add($brand, $wave, $admin, $script->ulid);
                    $line = WaveScriptLine::withoutGlobalScopes()->where('script_id', $script->id)->orderByDesc('position')->firstOrFail();
                    $lines->update($brand, $wave, $admin, $script->ulid, $line->ulid, ['texts' => ['en' => "Line {$i}: show the bag on the counter", 'sk' => "Riadok {$i}: ukážte tašku na pulte", 'hu' => "{$i}. sor: a táska a pulton"]], (int) $line->revision);
                    $lines->brollAdd($brand, $wave, $admin, $script->ulid, WaveScriptLine::withoutGlobalScopes()->whereKey($line->id)->firstOrFail()->ulid);
                }
            }
            app(ScriptService::class)->updateBrief($brand, $wave, $admin, $script->ulid, ['setting' => "A kitchen at lunchtime, daylight (script {$n})"], WaveScript::withoutGlobalScopes()->whereKey($script->id)->firstOrFail()->brief_revision);
            $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
            app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));
        }
        app(HandoffSendService::class)->send($brand, $wave, $agency, $admin, $slot->ulid, ['acknowledge_warnings' => true]);
        $this->flagsOn();

        return ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
    }

    /** One real request through the application kernel, as the given user. */
    private function call_(User $user, string $method, string $uri, array $payload = []): void
    {
        $this->flagsOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, $payload, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $payload === [] ? null : (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl63WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagsOn();
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function fill(array $c): void
    {
        $slots = app(FootageCreatorService::class)->view($c['creator'], $c['assignment'])['slots'];
        $files = ['pl63-clip-a.mp4', 'pl63-clip-b.mp4', 'pl63-clip-c.mov'];
        foreach ($slots as $i => $slot) {
            if ($slot['required'] === true && $slot['state'] === 'empty') {
                $this->upload($c, $i, $files[$i % 3]);
            }
        }
    }

    /** One clip of one slot, by the same calls the app makes. @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function upload(array $c, int $index, string $file): void
    {
        $path = __DIR__.'/walk-media/'.$file;
        $bytes = (string) file_get_contents($path);
        if ($bytes === '') {
            throw new RuntimeException("Pl63WalkSeeder: {$file} is missing from database/seeders/walk-media.");
        }
        $svc = app(FootageCreatorService::class);
        $slot = $svc->view($c['creator'], $c['assignment'])['slots'][$index];
        $mime = str_ends_with($file, '.mov') ? 'video/quicktime' : 'video/mp4';
        $start = $svc->start($c['creator'], $c['user'], $c['assignment'], $slot['id'], ['size' => strlen($bytes), 'filename' => $file, 'mime' => $mime, 'last_modified' => (int) filemtime($path) * 1000]);
        $parts = $svc->signParts($c['creator'], $c['assignment'], $start['clip'], range(1, (int) $start['part_count']))['parts'];
        foreach ($parts as $part) {
            $slice = substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']);
            $this->put($part['url'], $slice);
        }
        $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
    }

    /**
     * PL-6X.2 B2: a voice take (WAV) on the first hook or line that has a video, before the creator submits, so the agency's review
     * dialog shows TWO files of ONE block (each with its own Approve and Ask to re-film). The same calls the app makes.
     *
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c
     */
    private function voiceBesideFirstVideo(array $c): void
    {
        $svc = app(FootageCreatorService::class);
        $block = null;
        foreach ($svc->view($c['creator'], $c['assignment'])['slots'] as $s) {
            if (($s['kind'] ?? null) !== 'broll' && ($s['video']['state'] ?? 'empty') !== 'empty' && ($s['voice'] ?? null) === null) {
                $block = $s['id'];
                break;
            }
        }
        if ($block === null) {
            throw new RuntimeException('Pl63WalkSeeder: no hook or line with a video and no voice file yet.');
        }
        $bytes = WalkBytes::wav();
        $start = $svc->start($c['creator'], $c['user'], $c['assignment'], $block, ['size' => strlen($bytes), 'filename' => 'voice-take.wav', 'mime' => 'audio/wav']);
        foreach ($svc->signParts($c['creator'], $c['assignment'], $start['clip'], range(1, (int) $start['part_count']))['parts'] as $part) {
            $this->put($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
        }
        $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
    }

    private function put(string $url, string $bytes): void
    {
        if (self::$putPart !== null) {
            (self::$putPart)($url, $bytes);

            return;
        }
        $r = Http::withBody($bytes, 'application/octet-stream')->put($url);
        if (! $r->successful()) {
            throw new RuntimeException('Pl63WalkSeeder: the store refused a part ('.$r->status().').');
        }
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function submit(array $c): void
    {
        app(FootageSubmitService::class)->submit($c['creator'], $c['user'], $c['assignment'], true);
        $this->flagsOn();
    }

    /**
     * What the agency sees of one creator's footage (the review view), as a list of slots that have a clip.
     *
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c
     * @return list<array<string, mixed>>
     */
    private function review(Wave $wave, User $admin, array $c): array
    {
        $view = app(FootageReviewService::class)->view($wave, $c['slot']->ulid);

        $files = [];
        foreach ($view['slots'] as $block) {
            foreach (['video', 'voice'] as $lane) {
                if (($block[$lane]['clip'] ?? null) !== null && $block[$lane]['state'] === 'uploaded') {
                    $files[] = $block[$lane];
                }
            }
        }

        return $files;
    }

    private function flagsOn(): void
    {
        Feature::flushCache();
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, HandoffEnabled::NAME, 'portal_enabled'] as $flag) {
            Feature::activate($flag);
        }
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
