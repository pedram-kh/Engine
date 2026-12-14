<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Drafting\Fields;
use App\Modules\Ai\Drafting\Instructions;
use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use ReflectionProperty;
use RuntimeException;

/**
 * PL-9.1 walk data: the AI drafts. Runs after {@see Pl8WalkSeeder} on the same throwaway database (`walk:seed-pl8 --ai-waves`) and moves
 * nothing of the earlier walks: it adds one brand of its own to the walk agency, "Oatvane", with a questionnaire answered richly enough for
 * a real model to work from, and five waves. EVERYTHING ABOUT OATVANE IS INVENTED: no real brand, person, product, number or claim.
 *
 * No spending limit is set and no run is made: the admin sets the limits in the admin app, and the people of the walk ask for the drafts.
 * The second agency of the walk ("PL-3.2 Walk Agency B", Bea Admin) has no AI use at all and is left as it is.
 *
 * The waves are built by the product's own calls, the answers through the questionnaire's own service as the brand's person (Vera).
 */
final class Pl91WalkSeeder extends Seeder
{
    public const string BRAND = 'Oatvane';

    public const string VERA = 'vera@client.example.test';

    // The client sees a wave's name in the portal, so no name says "AI": the portal must not have that word anywhere.
    public const string EMPTY = 'Oat 1 · no USPs';

    public const string TWO = 'Oat 2 · two USPs by hand';

    public const string APPROVED = 'Oat 3 · USPs approved';

    public const string HALF = 'Oat 4 · matrix half filled';

    public const string LIVE = 'Oat 5 · shared with the client';

    public const string MARKED = 'Oat 6 · drafts with marks';

    /** title, explainer, creative angle, copy seed */
    private const array USPS = [
        ['Warm in ninety seconds', 'Pour hot water into the cup, wait a minute and a half, stir, eat. No pan, no milk, nothing to wash.', 'The kettle is still boiling and breakfast is already being eaten', 'Done before the kettle clicks off.'],
        ['Full until lunch', 'Every cup has 14 grams of protein from oats and peas, so the eleven o\'clock hunger does not come.', 'A meeting that runs late, and nobody looks at the biscuits', 'Eleven o\'clock came. Hunger did not.'],
        ['Nothing to hide in it', 'Seven ingredients, all on the front of the cup. No sweetener and no flavouring.', 'Reading the whole list in one breath', 'Seven things. You can say them all.'],
    ];

    /** title, invented first name, pronoun, summary, core job */
    private const array PERSONAS = [
        ['The parent out of the door', 'Katka', 'she', 'Two school runs before eight. Feeds everybody and eats standing up.', 'Get something warm inside before the day starts'],
        ['The early shift worker', 'Milo', 'he', 'Starts at five, eats at the machine in the corridor and regrets it.', 'A breakfast that keeps until the first long break'],
        ['The desk starter', 'Sona', 'she', 'Skips breakfast at home and is hungry at her desk by ten.', 'Eat properly without leaving the desk'],
    ];

    /** persona, USP, level, message line, why: five of the nine cells, filled by a person */
    private const array CELLS = [
        [0, 0, 'priority', 'Breakfast, and you still catch the bus.', 'Time is the whole problem of this morning.'],
        [0, 1, 'support', 'You eat once, and it holds.', 'Nobody remembers to snack on a school morning.'],
        [1, 1, 'priority', 'It is still with you at the first break.', 'Five hours is a long way on a coffee.'],
        [1, 2, 'low', null, 'The list of ingredients is not why this person chooses.'],
        [2, 0, 'support', 'The office kettle is all you need.', 'There is no kitchen at the desk.'],
    ];

    /** persona, USP, level, message line, why: seven drafts for the nine cells of "Oat 6" */
    private const array DRAFTS = [
        [0, 0, 'priority', 'Breakfast, and the shoes are on.', 'Ninety seconds is what this morning has.'],
        [0, 1, 'support', 'You eat once, and it holds till lunch.', 'A parent feels the gap too, but time is the bigger problem, so U1 leads.'],
        [0, 2, 'low', null, 'The list of ingredients does not decide a school morning.'],
        [1, 1, 'priority', 'Five in the morning to the first long break, on one cup and without thinking of the machine in the corridor once. It holds that long, and then some more.', 'Keeping until the break is the whole job of this breakfast.'],
        [1, 0, 'support', 'Hot water is all the corridor has. It is enough.', 'There is a tap and no kitchen.'],
        [2, 0, 'priority', 'The office kettle makes breakfast.', 'It works without leaving the desk.'],
        [2, 2, 'support', 'Seven ingredients, read on the way to the desk.', 'Reads labels when there is time for it.'],
    ];

    /** The answers of the questionnaire, key => value. The contact, the target and the account are there to be seen NOT being sent. */
    private const array ANSWERS = [
        'contact_primary' => ['rows' => [['name' => 'Vera Client', 'role' => 'Marketing lead', 'email' => self::VERA]]],
        'goal_primary' => ['choice' => ['new_customers', 'sales']],
        'cpa_target' => ['number' => 14],
        'audience_primary' => ['text' => 'People aged 25 to 45 in small towns and city edges who leave home before half past seven. They want a real breakfast but have five minutes for it, so most days they have none, or something sweet from a machine.'],
        'audience_secondary' => ['text' => 'People who work early or rotating shifts (warehouses, hospitals, bakeries) and need food that keeps them going for five hours.'],
        'pain_point' => ['text' => 'Breakfast falls out of the morning. By ten they are hungry and irritated, buy something sweet, and are hungry again at eleven.'],
        'emotional_driver' => ['text' => 'To feel that the morning is under control, and that they looked after themselves before looking after everyone else.'],
        'why_choose' => ['text' => 'The only warm oat breakfast that needs hot water and ninety seconds, and still holds until lunch.'],
        'brand_feel' => ['choice' => ['warm', 'playful', 'authentic']],
        'provocative' => ['choice' => ['3']],
        'red_lines' => ['text' => "Never say that it helps anyone lose weight or diet.\nNever compare with another brand by name.\nNever show or suggest that a child eats alone or is neglected.\nNever call it a medicine or say that it treats anything."],
        'products' => ['rows' => [
            ['name' => 'Oatvane Cup, apple and cinnamon', 'url_link' => 'https://oatvane.example.test/apple'],
            ['name' => 'Oatvane Cup, plain with sea salt', 'url_link' => 'https://oatvane.example.test/plain'],
            ['name' => 'Oatvane Box of 12', 'url_link' => 'https://oatvane.example.test/box'],
        ]],
        'core_benefit' => ['text' => 'A warm breakfast that takes ninety seconds and keeps you full until lunch.'],
        'usps' => ['rows' => [
            ['title' => 'Ninety seconds, only hot water', 'explainer' => 'The oats are steamed and rolled thin at our mill, so they are soft after ninety seconds in the cup.'],
            ['title' => 'Full until lunch', 'explainer' => '14 grams of protein a cup, from oats and peas.'],
            ['title' => 'The cup goes in the paper bin', 'explainer' => 'Cup and lid are paper, with no plastic lining.'],
        ]],
        'pricing' => ['text' => 'One cup is 1.90 euro, the box of 12 is 19.90 euro.'],
        'offers' => ['text' => 'First box half price with a monthly subscription. The subscription can be paused at any time.'],
        'objections' => ['rows' => [
            ['text' => 'Instant porridge is mush with sugar in it.'],
            ['text' => 'I can make porridge at home for a tenth of the price.'],
            ['text' => 'Will it really keep me full?'],
        ]],
        'proof_claims' => ['text' => "14 g of protein in a cup (on the label).\nIn our own test with 120 customers, 8 of 10 said that they were not hungry before noon.\nMade in our own mill since 2019."],
        'legal_constraints' => ['text' => 'The words "protein" and "full until lunch" may be used; "healthy" may not. Every mention of the customer test must say that it was our own.'],
        'meta_account_id' => ['text' => 'oatvane-invented-account'],
    ];

    private Pl73WalkSeeder $p73;

    private Agency $agency;

    private Brand $brand;

    private User $admin;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl91WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl91WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $this->p73 = new Pl73WalkSeeder;
        $this->agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $this->admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        if (Brand::query()->where('agency_id', $this->agency->id)->where('name', self::BRAND)->exists()) {
            $this->flagOn();
            $this->say('PL-9.1 walk data is already there.');

            return;
        }
        $this->p73->flagsOn();
        $this->brand = Brand::factory()->forAgency($this->agency->id)->create([
            'name' => self::BRAND, 'slug' => 'pl91-oatvane', 'color' => 'orange', 'industry' => 'food',
            'description' => 'Oatvane makes a warm oat breakfast in a paper cup. Pour in hot water, wait ninety seconds, eat. The oats are steamed and rolled at its own small mill. An invented brand for this walk.',
        ]);
        app(TenancyContext::class)->runAs($this->agency->id, fn () => $this->questionnaire());

        $this->wave(self::EMPTY);

        $two = $this->wave(self::TWO);
        $this->usps($two, 2);
        $this->personas($two, 2);   // an empty matrix to begin from

        $approved = $this->wave(self::APPROVED);
        $this->usps($approved, 2);
        $this->shareUsps($approved);
        $this->strategy($approved, 'POST', 'sections/usps/client-answer', ['status' => 'approved', 'reason' => 'Vera said yes by phone (walk data).']);

        $this->half($this->wave(self::HALF));

        $live = $this->wave(self::LIVE);
        $this->usps($live, 1);
        $this->shareUsps($live);

        $this->marked($this->wave(self::MARKED));

        $this->flagOn();
        $this->say('PL-9.1 walk data: the brand "'.self::BRAND.'" (invented) with an answered questionnaire and six waves, Oat 1 to Oat 6. AI drafts are on in this database only; NO spending limit is set.');
    }

    private function questionnaire(): void
    {
        app(BrandPortalAddress::class)->ensure($this->brand);
        $vera = app(ClientPeopleService::class)->add($this->agency, $this->brand, $this->admin, 'Vera Client', self::VERA);
        $service = app(QuestionnaireService::class);
        $service->send($this->agency, $this->brand, $this->admin);
        foreach (self::ANSWERS as $key => $value) {
            $service->answer($vera, $key, $value, 0);
        }
    }

    private function wave(string $name): Wave
    {
        // The cache only, as in the PL-8 walk: the product's own rate limits must not refuse the seed.
        Artisan::call('cache:clear');

        return $this->p73->emptyWave($this->agency, $this->brand, $this->admin, "/api/v1/agencies/{$this->agency->ulid}/editing", $name, self::BRAND.' '.$name)['wave'];
    }

    /** @return list<string> ulids */
    private function usps(Wave $wave, int $count): array
    {
        $ids = [];
        foreach (array_slice(self::USPS, 0, $count) as [$title, $explainer, $angle, $seed]) {
            $ids[] = (string) $this->strategy($wave, 'POST', 'usps', ['title' => $title, 'explainer' => $explainer, 'creative_angle' => $angle, 'copy_seed' => $seed])['data']['id'];
        }

        return $ids;
    }

    /** @return list<string> ulids */
    private function personas(Wave $wave, int $count): array
    {
        $ids = [];
        foreach (array_slice(self::PERSONAS, 0, $count) as [$title, $name, $pronoun, $summary, $job]) {
            $ids[] = (string) $this->strategy($wave, 'POST', 'personas', ['market' => $this->market($wave), 'title' => $title, 'name' => $name, 'pronoun' => $pronoun, 'summary' => $summary, 'core_job' => $job])['data']['id'];
        }

        return $ids;
    }

    private function market(Wave $wave): string
    {
        return (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
    }

    private function half(Wave $wave): void
    {
        $sk = $this->market($wave);
        $usps = $this->usps($wave, 3);
        $personas = $this->personas($wave, 3);
        $this->strategy($wave, 'PUT', 'matrix/cells', ['market' => $sk, 'cells' => array_map(
            static fn (array $c): array => ['persona' => $personas[$c[0]], 'usp' => $usps[$c[1]], 'level' => $c[2], 'message_line' => $c[3], 'rationale' => $c[4]],
            self::CELLS,
        )]);
    }

    /**
     * Drafts of a matrix that wait for a person, as if the model had answered (fixes F6 and F7 of the walk of 2026-12-14): seven of the nine
     * cells, one with an internal code in its reason, one with a line that is too long. Written here, not by a provider; no amount is used.
     */
    private function marked(Wave $wave): void
    {
        $this->usps($wave, 3);
        $this->personas($wave, 3);
        $market = WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->firstOrFail();
        app(TenancyContext::class)->runAs($this->agency->id, function () use ($wave, $market): void {
            $usps = Fields::usps($wave);
            $personas = Fields::personas($wave, $market);
            $run = AiRun::query()->create([
                'agency_id' => $this->agency->id, 'brand_id' => $this->brand->id, 'wave_id' => $wave->id, 'market_id' => $market->id, 'kind' => AiKind::Matrix,
                'state' => AiRunState::Done, 'asked_by_user_id' => $this->admin->id, 'asked_at' => now(), 'finished_at' => now(), 'provider' => 'fake',
                'model' => 'sample-texts', 'instructions_version' => Instructions::VERSION, 'basis_hash' => Fields::hash($usps, $personas),
            ]);
            foreach (self::DRAFTS as $i => [$persona, $usp, $level, $line, $why]) {
                AiDraft::query()->create([
                    'agency_id' => $this->agency->id, 'run_id' => $run->id, 'wave_id' => $wave->id, 'market_id' => $market->id, 'kind' => AiKind::Matrix,
                    'usp_id' => $usps[$usp]?->id, 'persona_id' => $personas[$persona]?->id, 'position' => $i + 1, 'state' => AiDraftState::Proposed,
                    'content' => ['level' => $level, 'message_line' => $line, 'rationale' => $why], 'checks' => ['own_codes' => []],
                ]);
            }
        });
    }

    private function shareUsps(Wave $wave): void
    {
        $this->p73->request($this->admin, 'PUT', $this->url($wave).'/client-sharing/sections', ['section' => 'usps', 'market' => null, 'shared' => true]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function strategy(Wave $wave, string $method, string $path, array $body = []): array
    {
        return $this->p73->request($this->admin, $method, $this->url($wave)."/strategy/{$path}", $body);
    }

    private function url(Wave $wave): string
    {
        return "/api/v1/agencies/{$this->agency->ulid}/brands/{$this->brand->ulid}/waves/{$wave->ulid}";
    }

    private function flagOn(): void
    {
        $this->p73->flagsOn();
        Feature::activate(ClientAdReviewEnabled::NAME);
        Feature::activate(AiEnabled::NAME);
    }

    private function say(string $message): void
    {
        if ((new ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
