<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Boards\Services\BoardCardMoveService;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Features\WavesEnabled;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-6.1 walk data, on top of the PL-5.1 walk (which it runs first). Throwaway databases only: it refuses a database named
 * "catalyst" and any environment but local and testing. Every state is made by calling the product's own endpoints (the agency
 * accepts an application, a creator accepts an invitation), so the data is what the product would have written. The five flags are
 * switched on in the throwaway database.
 *
 * What the walk finds in "Scripts Wave 1" (campaign "Bolt Scripts Campaign", for-a-wave) of brand Bolt Food, agency A:
 * - Tomáš: invited, has not answered.
 * - Nina Novotná: invited, then accepted as a candidate (the creator's own accept; no contract, no hold).
 * - Astrid: applied; the agency accepted the application. She is a candidate the agency has not told (a silent applicant): she still
 *   reads "Applied" on her phone.
 * - Katarína: applied; her application is still pending.
 * - Lucia: accepted and approved by the client (the "approved by the client" warning applies).
 * - Martin: his card is already in Filming ("not selected" is refused).
 * - Jana: declined.
 * And a NORMAL campaign "Fresko spring" next to it, on which Lucia and Nina are also invited (the control: the old wording and rules).
 * Every creator signs in with the walk password (`Pl32WalkSeeder::PASSWORD`).
 */
final class Pl61WalkSeeder extends Seeder
{
    public const string NORMAL_CAMPAIGN = 'Fresko spring';

    public const string NINA = 'nina'.Pl32WalkSeeder::DOMAIN;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl61WalkSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst') {
            throw new RuntimeException('Pl61WalkSeeder never runs against the database named "catalyst".');
        }

        $this->call(Pl51WalkSeeder::class);

        if (Campaign::query()->withoutGlobalScopes()->where('name', self::NORMAL_CAMPAIGN)->exists()) {
            $this->say('PL-6.1 walk data is already there.');

            return;
        }

        $this->flagsOn();

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $creatorOf = static fn (string $local): Creator => Creator::query()->withoutGlobalScopes()->whereIn('user_id', User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->select('id'))->firstOrFail();

        // Nina: a new creator on the roster and in the wave, invited by the agency (the real invite endpoint), then she accepts.
        $legacy = new Pl32WalkSeeder;
        $nina = $legacy->creator($agency, $admin, 'nina', 'Nina Novotná', 'SK', ['lifestyle']);
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        $offer = ['agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR'];
        $this->call_($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $nina->ulid] + $offer);
        // The wave's picker takes a creator who was invited or applied, so the slot comes after the invitation.
        app(WaveCreatorService::class)->add($brand, $wave, $admin, $sk, [$nina->ulid], null);
        $ninaAssignment = $this->assignmentOf($campaign, $nina);
        $this->call_(User::query()->findOrFail($nina->user_id), 'POST', "/api/v1/creators/me/assignments/{$ninaAssignment->ulid}/accept");

        // Astrid: the agency accepts her application (silent on a wave campaign with the flag on).
        $astrid = $creatorOf('astrid');
        $application = CampaignApplication::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $astrid->id)->firstOrFail();
        $this->call_($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/applications/{$application->ulid}/accept", []);

        // Martin: his card moves to Filming (the stage "not selected" refuses).
        $this->moveCard($campaign, $creatorOf('martin'), 'filming', $admin);

        // The control: a normal campaign beside the wave, Lucia and Nina invited to it.
        $normal = Campaign::factory()->active()->listed()->create([
            'agency_id' => $agency->id, 'brand_id' => $brand->id, 'created_by_user_id' => $admin->id, 'name' => self::NORMAL_CAMPAIGN, 'budget_minor_units' => 800_000,
        ]);
        foreach ([$creatorOf('lucia'), $nina] as $creator) {
            CampaignAssignment::factory()->create([
                'agency_id' => $agency->id, 'brand_id' => $brand->id, 'campaign_id' => $normal->id, 'creator_id' => $creator->id,
                'status' => AssignmentStatus::Invited, 'invited_at' => now()->subDay(),
            ]);
        }

        $this->say('PL-6.1 walk data: Tomáš invited; Nina invited and accepted; Astrid accepted by the agency (silent); Katarína pending; Lucia client-approved; Martin in Filming; Jana declined; a normal campaign "'.self::NORMAL_CAMPAIGN.'" beside it. Every account uses the walk password.');
    }

    private function assignmentOf(Campaign $campaign, Creator $creator): CampaignAssignment
    {
        return CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
    }

    private function moveCard(Campaign $campaign, Creator $creator, string $stage, User $actor): void
    {
        $assignment = $this->assignmentOf($campaign, $creator);
        $card = BoardCard::query()->withoutGlobalScopes()->where('assignment_id', $assignment->id)->firstOrFail();
        $column = BoardColumn::query()->withoutGlobalScopes()->where('board_id', $card->board_id)->where('stage_key', $stage)->firstOrFail();
        // The rule-driven move must run inside its caller's transaction (the tests' own wrapper hid that on a real database).
        DB::transaction(fn () => app(BoardCardMoveService::class)->moveByRule($card, $column, 'wave_creator.walk_seed', $actor->id));
    }

    /** One real request through the application kernel, as the given user. */
    private function call_(User $user, string $method, string $uri, array $payload = []): void
    {
        $this->flagsOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, $payload, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $payload === [] ? null : (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl61WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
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
