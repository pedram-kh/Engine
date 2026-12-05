<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Database\Factories\AgencyFactory;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Enums\RelationshipStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Portal\Services\ClientSharingService;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffCreatorService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Features\WavesEnabled;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Closure;
use Faker\Factory;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-6X.1 ruling 13: the STAGING world. Everything is made by the product's own services; every person it creates gets an address
 * made by `$email(slug)` (the operator's pattern) and the operator's password. Nothing here knows a mailbox or a password.
 *
 * What it builds (agency slug {@see self::AGENCY_SLUG}):
 * - Agency people: admin, manager, staff.
 * - Brand "Portal Brand": a portal, two client people, two shared waves (the first with the creators below).
 * - Brand "Questionnaire Unsent", "Questionnaire Half" (sent, about half the required questions answered, by two people), "Questionnaire
 *   Submitted": each with two client people.
 * - Creators in every PL-6 brief and footage state: brief not sent, sent and unread, declined, half uploaded, submitted, re-film asked,
 *   approved, brief updated after clips, a voice take on a hook, four extra files, and 30 extra files.
 *
 * It needs the model factories (Faker): they are what the walk seeders use too. {@see self::available()} says whether they are there.
 */
final class StagingOnboardingSeed
{
    public const string AGENCY_SLUG = 'onboarding-staging';

    /** @var list<string> the flags the seed needs ON (the command checks, or switches them on when told to) */
    public const array FLAGS = [WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, HandoffEnabled::NAME, 'portal_enabled', ClientOnboardingEnabled::NAME];

    private OnboardingScenes $scenes;

    /**
     * @param  Closure(string): string  $email  the address of a person, from a short slug
     * @param  bool  $switchFlags  switch the needed flags ON (false: they must already be on; the command checks that first)
     */
    public function __construct(private readonly Closure $email, private readonly string $password, private readonly bool $switchFlags = false)
    {
        $this->scenes = new OnboardingScenes($email);
    }

    public static function available(): bool
    {
        return class_exists(Factory::class);
    }

    /** @return list<string> one line per thing built (no address, no password) */
    public function run(): array
    {
        if (Agency::query()->withoutGlobalScopes()->where('slug', self::AGENCY_SLUG)->exists()) {
            throw new RuntimeException('The staging onboarding data is already there. Remove it first with staging:clean-onboarding.');
        }
        $this->flagsOn();

        $agency = AgencyFactory::new()->createOne(['name' => 'Onboarding Staging Agency', 'slug' => self::AGENCY_SLUG, 'country_code' => 'SK']);
        $admin = User::factory()->agencyAdmin($agency)->create(['email' => ($this->email)('agency-admin'), 'name' => 'Staging Admin', 'password' => $this->password]);
        User::factory()->agencyManager($agency)->create(['email' => ($this->email)('agency-manager'), 'name' => 'Staging Manager', 'password' => $this->password]);
        User::factory()->agencyStaff($agency)->create(['email' => ($this->email)('agency-staff'), 'name' => 'Staging Staff', 'password' => $this->password]);

        $brands = [];
        foreach (['portal' => 'Portal Brand', 'unsent' => 'Questionnaire Unsent', 'half' => 'Questionnaire Half', 'submitted' => 'Questionnaire Submitted'] as $key => $name) {
            $brands[$key] = Brand::factory()->forAgency($agency->id)->create(['name' => $name, 'slug' => 'onboarding-staging-'.$key, 'color' => 'green']);
        }

        $people = [];
        foreach ($brands as $key => $brand) {
            app(BrandPortalAddress::class)->ensure($brand);
            $first = app(ClientPeopleService::class)->add($agency, $brand, $admin, ucfirst($key).' Client One', ($this->email)("client-{$key}-1"));
            $second = app(ClientPeopleService::class)->add($agency, $brand, $admin, ucfirst($key).' Client Two', ($this->email)("client-{$key}-2"));
            DB::table('client_people')->where('id', $second->id)->update(['status' => ClientPerson::STATUS_ACTIVE, 'activated_at' => now()]);
            $people[$key] = [$first->refresh(), $second->refresh()];
        }

        [$wave1, $campaign1] = $this->wave($agency, $brands['portal'], $admin, 'Staging Wave 1');
        [$wave2] = $this->wave($agency, $brands['portal'], $admin, 'Staging Wave 2');
        $this->share($brands['portal'], $wave1, $admin);
        $this->share($brands['portal'], $wave2, $admin);

        $lines = ['agency: admin, manager, staff', 'brand Portal Brand: a portal, two client people, two shared waves'];

        $this->scenes->half($agency, $brands['half'], $admin, $people['half'][0], $people['half'][1]);
        $this->scenes->submitted($agency, $brands['submitted'], $admin, $people['submitted'][0]);
        $lines[] = 'questionnaire: unsent (Questionnaire Unsent), sent and half answered (Questionnaire Half), submitted (Questionnaire Submitted)';

        foreach ($this->creatorStates() as $slug => [$name, $scripts, $state]) {
            $c = $this->creator($agency, $admin, $slug, $name);
            $c = $this->place($agency, $brands['portal'], $wave1, $campaign1, $admin, $c, $scripts, $state !== 'brief_not_sent');
            $this->state($agency, $brands['portal'], $wave1, $admin, $c, $state);
        }
        $lines[] = 'creators: brief not sent, sent and unread, declined, half uploaded, submitted, re-film asked, approved, updated after clips, a voice take, four extras, 30 extras';

        return $lines;
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> slug => [name, scripts, state] */
    private function creatorStates(): array
    {
        return [
            'creator-not-sent' => ['Creator Brief Not Sent', 1, 'brief_not_sent'],
            'creator-unread' => ['Creator Sent Unread', 1, 'sent_unread'],
            'creator-declined' => ['Creator Declined', 1, 'declined'],
            'creator-half' => ['Creator Half Uploaded', 1, 'half'],
            'creator-submitted' => ['Creator Submitted', 1, 'submitted'],
            'creator-refilm' => ['Creator Re-film Asked', 1, 'refilm'],
            'creator-approved' => ['Creator Approved', 1, 'approved'],
            'creator-update' => ['Creator Brief Updated', 1, 'update'],
            'creator-voice' => ['Creator Voice Take', 1, 'voice'],
            'creator-extras' => ['Creator Four Extras', 1, 'extras4'],
            'creator-extras-30' => ['Creator Thirty Extras', 2, 'extras30'],
        ];
    }

    /** @return array{user: User, creator: Creator, slot: ?WaveCreator, assignment: ?string} */
    private function creator(Agency $agency, User $admin, string $slug, string $name): array
    {
        $user = User::factory()->creator()->create(['email' => ($this->email)($slug), 'name' => $name, 'password' => $this->password]);
        $creator = Creator::factory()->approved()->kycVerified()->withContact()->create([
            'user_id' => $user->id, 'display_name' => $name, 'country_code' => 'SK', 'primary_language' => 'sk', 'categories' => ['lifestyle', 'food'], 'is_discoverable' => true,
        ]);
        AgencyCreatorRelation::factory()->create([
            'agency_id' => $agency->id, 'creator_id' => $creator->id, 'relationship_status' => RelationshipStatus::Roster,
            'is_blacklisted' => false, 'invited_by_user_id' => $admin->id, 'owner_user_id' => $admin->id,
        ]);

        return ['user' => $user, 'creator' => $creator, 'slot' => null, 'assignment' => null];
    }

    /**
     * Invited, accepted, approved, `$scripts` approved scripts, and the brief sent (when `$send`).
     *
     * @param  array{user: User, creator: Creator, slot: ?WaveCreator, assignment: ?string}  $c
     * @return array{user: User, creator: Creator, slot: WaveCreator, assignment: string}
     */
    private function place(Agency $agency, Brand $brand, Wave $wave, Campaign $campaign, User $admin, array $c, int $scripts, bool $send): array
    {
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        $this->flagsOn();
        $this->call($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $c['creator']->ulid, 'agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR']);
        app(WaveCreatorService::class)->add($brand, $wave, $admin, $sk, [$c['creator']->ulid], null);
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $c['creator']->id)->firstOrFail();
        $this->call($c['user'], 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept");
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $c['creator']->id)->firstOrFail();
        app(ClientAnswerService::class)->creator($brand, $wave, $slot->ulid, 'approved', ClientActor::agency($admin, 'The client said yes (staging data).'));

        for ($n = 1; $n <= $scripts; $n++) {
            $this->approvedScript($brand, $wave, $admin, $slot, $n, "Script {$n}: lunch for the whole floor");
        }
        if ($send) {
            app(HandoffSendService::class)->send($brand, $wave, $agency, $admin, $slot->ulid, ['acknowledge_warnings' => true]);
        }
        $this->flagsOn();

        return ['user' => $c['user'], 'creator' => $c['creator'], 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
    }

    private function approvedScript(Brand $brand, Wave $wave, User $admin, WaveCreator $slot, int $n, string $text): void
    {
        $script = app(ScriptService::class)->create($brand, $wave, $admin, $slot->ulid);
        foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $hook) {
            app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => ['en' => $text]]], (int) $hook->revision);
        }
        app(ScriptService::class)->updateBrief($brand, $wave, $admin, $script->ulid, ['setting' => "A kitchen at lunchtime, daylight (script {$n})"], WaveScript::withoutGlobalScopes()->whereKey($script->id)->firstOrFail()->brief_revision);
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes (staging data).'));
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function state(Agency $agency, Brand $brand, Wave $wave, User $admin, array $c, string $state): void
    {
        if (in_array($state, ['brief_not_sent', 'sent_unread'], true)) {
            return;
        }
        HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $c['slot']->id)->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
        $review = app(FootageReviewService::class);
        switch ($state) {
            case 'declined':
                app(HandoffCreatorService::class)->decline($c['creator'], $c['user'], $c['assignment'], 'I am not free on those days.');
                break;
            case 'half':
                $this->clip($c, 0, 'pl63-clip-a.mp4');
                break;
            case 'submitted':
                $this->fill($c);
                $this->submit($c);
                break;
            case 'refilm':
                $this->fill($c);
                $this->submit($c);
                $first = $this->uploaded($review->view($wave, $c['slot']->ulid)['slots'])[0];
                $review->refilm($wave, $admin, $c['slot']->ulid, $first['clip']['id'], 'Please film it again with more daylight.');
                break;
            case 'approved':
                $this->fill($c);
                $this->submit($c);
                foreach ($this->uploaded($review->view($wave, $c['slot']->ulid)['slots']) as $slot) {
                    $review->approve($wave, $admin, $c['slot']->ulid, $slot['clip']['id']);
                }
                break;
            case 'update':
                $this->fill($c);
                $this->submit($c);
                $script = WaveScript::withoutGlobalScopes()->where('wave_id', $wave->id)->where('wave_creator_id', $c['slot']->id)->orderBy('id')->firstOrFail();
                $hook = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->firstOrFail();
                app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => ['en' => 'New words after the clips were filmed']]], (int) $hook->revision);
                $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
                app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes (staging data).'));
                app(HandoffSendService::class)->update($brand, $wave, $agency, $admin, $c['slot']->ulid);
                $this->flagsOn();
                break;
            case 'voice':
                $this->scenes->audioOnSlot($c);
                break;
            case 'extras4':
                $this->fill($c);
                $this->scenes->extras($c, 4);
                break;
            case 'extras30':
                $this->fill($c);
                $this->scenes->extras($c, 30);
                break;
        }
    }

    /** @return array{0: Wave, 1: Campaign} */
    private function wave(Agency $agency, Brand $brand, User $admin, string $name): array
    {
        $campaign = Campaign::factory()->forWave()->active()->listed()->create([
            'agency_id' => $agency->id, 'brand_id' => $brand->id, 'created_by_user_id' => $admin->id, 'name' => $name.' Campaign', 'budget_minor_units' => 1_500_000,
        ]);
        $wave = Wave::factory()->forBrand($agency->id, $brand->id)->withMarkets([['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']]])
            ->create(['name' => $name, 'go_live_on' => now()->addDays(60)->toDateString(), 'created_by_user_id' => $admin->id, 'campaign_id' => $campaign->id]);
        foreach (['Affordability', 'Selection'] as $title) {
            WaveUsp::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'title' => $title]);
        }

        return [$wave, $campaign];
    }

    private function share(Brand $brand, Wave $wave, User $admin): void
    {
        app(ClientSharingService::class)->setSection($brand, $wave, $admin, ShareSection::Usps, null, true);
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function fill(array $c): void
    {
        $files = ['pl63-clip-a.mp4', 'pl63-clip-b.mp4', 'pl63-clip-c.mov'];
        foreach (app(FootageCreatorService::class)->view($c['creator'], $c['assignment'])['slots'] as $i => $slot) {
            if ($slot['required'] === true && $slot['state'] === 'empty') {
                $this->clip($c, $i, $files[$i % 3]);
            }
        }
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function clip(array $c, int $index, string $file): void
    {
        $path = database_path('seeders/walk-media/'.$file);
        $bytes = (string) @file_get_contents($path);
        if ($bytes === '') {
            throw new RuntimeException("The video {$file} is missing from database/seeders/walk-media.");
        }
        $svc = app(FootageCreatorService::class);
        $slot = $svc->view($c['creator'], $c['assignment'])['slots'][$index];
        $mime = str_ends_with($file, '.mov') ? 'video/quicktime' : 'video/mp4';
        $start = $svc->start($c['creator'], $c['user'], $c['assignment'], $slot['id'], ['size' => strlen($bytes), 'filename' => $file, 'mime' => $mime, 'last_modified' => (int) filemtime($path) * 1000]);
        foreach ($svc->signParts($c['creator'], $c['assignment'], $start['clip'], range(1, (int) $start['part_count']))['parts'] as $part) {
            $this->scenes->putPart($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
        }
        $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function submit(array $c): void
    {
        app(FootageSubmitService::class)->submit($c['creator'], $c['user'], $c['assignment'], true);
        $this->flagsOn();
    }

    /**
     * @param  list<array<string, mixed>>  $slots
     * @return list<array<string, mixed>>
     */
    private function uploaded(array $slots): array
    {
        return array_values(array_filter($slots, static fn (array $s): bool => $s['clip'] !== null && $s['state'] === 'uploaded'));
    }

    /** One real request through the application kernel, as the given user. @param  array<string, mixed>  $payload */
    private function call(User $user, string $method, string $uri, array $payload = []): void
    {
        $this->flagsOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, $payload, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $payload === [] ? null : (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        app(TenancyContext::class)->forget();
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("{$method} {$uri} answered {$response->getStatusCode()}.");
        }
        $this->flagsOn();
    }

    private function flagsOn(): void
    {
        Feature::flushCache();
        if ($this->switchFlags) {
            foreach (self::FLAGS as $flag) {
                Feature::activate($flag);
            }
        }
    }
}
