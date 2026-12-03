<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Boards\Services\BoardService;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Handoff\CampaignWorkEntry;
use App\Modules\Strategy\Handoff\HandoffCreatorService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Handoff\HandoffSweeper;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Features\WavesEnabled;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-6.2 walk data, on top of the PL-6.1 walk (which it runs first). Throwaway databases only: it refuses the database named "catalyst"
 * and any environment but local and testing. Every state is made by the product's own code (the invitation and the creator's accept go
 * through the real endpoints; the send, the viewing, the acknowledge, the decline, the update and the sweeper are the real services).
 *
 * What the walk finds in "Scripts Wave 1" (brand Bolt Food, agency A), every creator READY unless the line says otherwise (accepted
 * candidate, approved by the client, one approved script with English, Slovak and Hungarian text):
 * - Hana: ready, not sent. She also has a calendar entry "working on another campaign" from the OTHER agency (it must change nothing).
 * - Ivana: ready, and her script has English text only: the market's languages (Slovak, Hungarian) are missing, so the Send dialog shows the note.
 * - Oskar: brief SENT, not opened.        - Emil: VIEWED, not acknowledged.        - Filip: ACKNOWLEDGED.
 * - Zuzana: OVERDUE (the acknowledge date passed; the sweeper has told her and the agency).
 * - Peter: DECLINED (with a reason).      - Dana: UPDATE PENDING (she viewed the brief; a new approved script version was approved after it).
 * Every creator signs in with the walk password. Undo with {@see Pl62WalkCleanupSeeder}.
 */
final class Pl62WalkSeeder extends Seeder
{
    public const string FIRST = 'hana'.Pl32WalkSeeder::DOMAIN;

    /** @var array<string, string> local part => display name */
    public const array CREATORS = [
        'hana' => 'Hana Horváthová', 'ivana' => 'Ivana Kováčová', 'oskar' => 'Oskar Nagy', 'emil' => 'Emil Šimko', 'filip' => 'Filip Urban',
        'zuzana' => 'Zuzana Tóthová', 'peter' => 'Peter Baláž', 'dana' => 'Dana Procházková',
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl62WalkSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst' || DB::connection()->getDatabaseName() === 'catalyst_demo') {
            throw new RuntimeException('Pl62WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $this->call(Pl61WalkSeeder::class);

        if (User::query()->where('email', self::FIRST)->exists()) {
            $this->say('PL-6.2 walk data is already there.');

            return;
        }

        $this->flagsOn();
        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        // The send dates default from the wave: a go-live far enough away that the three dates are in the future.
        $wave->forceFill(['go_live_on' => CarbonImmutable::today()->addDays(45)->toDateString()])->save();

        $legacy = new Pl32WalkSeeder;
        $slots = [];
        foreach (self::CREATORS as $local => $name) {
            $creator = $legacy->creator($agency, $admin, $local, $name, 'SK', ['lifestyle']);
            $this->call_($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $creator->ulid, 'agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR']);
            app(WaveCreatorService::class)->add($brand, $wave, $admin, $sk, [$creator->ulid], null);
            $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
            $this->call_(User::query()->findOrFail($creator->user_id), 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept");
            $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
            app(ClientAnswerService::class)->creator($brand, $wave, $slot->ulid, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));
            $this->approvedScript($brand, $wave, $admin, $slot, $local !== 'ivana');
            $slots[$local] = [$slot, $creator];
        }

        $send = app(HandoffSendService::class);
        $creatorSide = app(HandoffCreatorService::class);
        $sendTo = function (string $local) use ($send, $brand, $wave, $agency, $admin, $slots): void {
            $this->flagsOn();
            $send->send($brand, $wave, $agency, $admin, $slots[$local][0]->ulid, ['acknowledge_warnings' => true]);
            $this->flagsOn();
        };
        $assignmentUlid = fn (string $local): string => (string) CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $slots[$local][1]->id)->value('ulid');
        $as = fn (string $local): User => User::query()->findOrFail($slots[$local][1]->user_id);

        foreach (['oskar', 'emil', 'filip', 'zuzana', 'peter', 'dana'] as $local) {
            $sendTo($local);
        }
        $creatorSide->view($slots['emil'][1], $assignmentUlid('emil'));
        $creatorSide->view($slots['filip'][1], $assignmentUlid('filip'));
        $creatorSide->acknowledge($slots['filip'][1], $as('filip'), $assignmentUlid('filip'));
        $creatorSide->decline($slots['peter'][1], $as('peter'), $assignmentUlid('peter'), 'I am not available for those days after all.');

        // Zuzana: the acknowledge date has passed (moved back by hand: the walk cannot wait), and the real sweeper tells her and the agency.
        DB::table('handoff_briefs')->whereIn('assignment_id', [CampaignAssignment::query()->withoutGlobalScopes()->where('ulid', $assignmentUlid('zuzana'))->value('id')])
            ->update(['ack_due_on' => CarbonImmutable::today()->subDay()->toDateString()]);
        $this->flagsOn();
        app(HandoffSweeper::class)->run(CarbonImmutable::now());

        // Dana: she opened the brief, then a NEW script version was sent to the client and approved: "Send update" is pending (and, once sent, her page shows the "updated" mark: the first look at version 1 is not an update).
        $creatorSide->view($slots['dana'][1], $assignmentUlid('dana'));
        $this->newApprovedVersion($brand, $wave, $admin, $slots['dana'][0]);

        // Hana: a calendar entry from the OTHER agency (the walk's agency B), on a campaign there. It informs; it prevents nothing.
        $other = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->first();
        $otherBrand = $other === null ? null : Brand::query()->withoutGlobalScopes()->where('agency_id', $other->id)->first();
        if ($other !== null && $otherBrand !== null) {
            $theirs = Campaign::factory()->active()->create(['agency_id' => $other->id, 'brand_id' => $otherBrand->id, 'name' => 'Walk campaign of another agency']);
            app(BoardService::class)->ensureBoard($theirs);
            $row = CampaignAssignment::factory()->create(['agency_id' => $other->id, 'brand_id' => $otherBrand->id, 'campaign_id' => $theirs->id, 'creator_id' => $slots['hana'][1]->id, 'status' => AssignmentStatus::Contracted]);
            CampaignWorkEntry::place($slots['hana'][1]->id, $row->id, CarbonImmutable::today()->addDays(3), CarbonImmutable::today()->addDays(20));
        }

        $this->say('PL-6.2 walk data: Hana ready (+ an entry from another agency); Ivana ready (Slovak text missing); Oskar sent; Emil viewed; Filip acknowledged; Zuzana overdue; Peter declined; Dana viewed, update pending. Every account uses the walk password.');
    }

    /** One approved script with English text (and Slovak unless asked not to), sent to the client and approved. */
    private function approvedScript(Brand $brand, Wave $wave, User $admin, WaveCreator $slot, bool $slovak, string $suffix = ''): WaveScript
    {
        $script = app(ScriptService::class)->create($brand, $wave, $admin, $slot->ulid);
        $this->writeHooks($brand, $wave, $admin, $script, 'Lunch for the whole floor, in ten minutes'.$suffix, $slovak ? 'Obed pre celé poschodie, za desať minút'.$suffix : null);
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));

        return $script->refresh();
    }

    private function newApprovedVersion(Brand $brand, Wave $wave, User $admin, WaveCreator $slot): void
    {
        $script = WaveScript::withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        $this->writeHooks($brand, $wave, $admin, $script, 'Lunch for the whole floor, ready in eight minutes', 'Obed pre celé poschodie, za osem minút');
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));
    }

    private function writeHooks(Brand $brand, Wave $wave, User $admin, WaveScript $script, string $english, ?string $slovak): void
    {
        // The walk's Slovakia market writes Slovak and Hungarian: a script with English only misses both.
        $texts = ['en' => $english] + ($slovak === null ? [] : ['sk' => $slovak, 'hu' => 'Ebéd az egész emeletnek (walk)']);
        foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $hook) {
            app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => $texts]], (int) $hook->revision);
        }
    }

    /** One real request through the application kernel, as the given user. */
    private function call_(User $user, string $method, string $uri, array $payload = []): void
    {
        $this->flagsOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, $payload, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $payload === [] ? null : (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl62WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagsOn();
    }

    /** The five flags, on in this throwaway database (re-armed because a request or a processed job can flush an in-memory store). */
    private function flagsOn(): void
    {
        Feature::flushCache();
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, HandoffEnabled::NAME] as $flag) {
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
