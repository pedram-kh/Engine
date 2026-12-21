<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptTextOrigin;
use App\Modules\Strategy\Handoff\HandoffSendService;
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
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Database\Seeders\Support\SeedConcept;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use ReflectionProperty;
use RuntimeException;

/**
 * PL-9.2 walk data: the AI drafts of concepts, scripts and translations. Runs after {@see Pl91WalkSeeder} (`walk:seed-pl8 --ai-waves
 * --ai-scripts`), adds six waves to its invented brand "Oatvane" and changes none of the first six. EVERYTHING IS INVENTED.
 *
 * No spending limit is set and no run is made. The texts with the mark "from an AI draft" are written here through the same service an accepted
 * draft goes through; the Slovak was written by the author of this file, who does not speak it, and nobody who does has read it.
 */
final class Pl92WalkSeeder extends Seeder
{
    // The client sees a wave's name in the portal, so no name says "AI" or "draft".
    public const string NO_CONCEPTS = 'Oat 7 · no concepts yet';

    public const string NO_SCRIPT = 'Oat 8 · a creator without a script';

    public const string HALF = 'Oat 9 · a script half written';

    public const string TWO_LANGUAGES = 'Oat 10 · a script for two languages';

    public const string IRISH = 'Oat 11 · a script for Ireland';

    public const string GIVEN = 'Oat 12 · with the creator and the client';

    public const string GIVEN_CREATOR = 'oat-olga';

    /** Line 3 as a person changed it after accepting. */
    public const string BY_PERSON = 'Je 11 hodín a ja som na jedlo zabudla. Vážne.';

    /** persona, USP, level, message line, why: all nine cells */
    private const array CELLS = [
        [0, 0, 'priority', 'Breakfast, and you still catch the bus.', 'Time is the whole problem of this morning.'],
        [0, 1, 'support', 'You eat once, and it holds.', 'Nobody remembers to snack on a school morning.'],
        [0, 2, 'low', null, 'The list of ingredients does not decide a school morning.'],
        [1, 0, 'support', 'Hot water is all the corridor has. It is enough.', 'There is a tap and no kitchen.'],
        [1, 1, 'priority', 'It is still with you at the first break.', 'Five hours is a long way on a coffee.'],
        [1, 2, 'low', null, 'The list of ingredients is not why this person chooses.'],
        [2, 0, 'priority', 'The office kettle is all you need.', 'There is no kitchen at the desk.'],
        [2, 1, 'support', 'Ten o\'clock comes, and nobody opens the drawer with the biscuits.', 'The hunger at ten is what this person knows best.'],
        [2, 2, 'support', 'Seven ingredients, read on the way to the desk.', 'Reads labels when there is time for it.'],
    ];

    /** persona, USPs, title, stage, angle, message, hook, points, payoff, call */
    private const array CONCEPTS = [
        [0, [0, 1], 'The kettle race', 'tofu', 'A race between the kettle and two pairs of small shoes.', 'Breakfast fits into the time the shoes take.', 'I have until the kettle clicks off.', ['The kettle goes on', 'Shoes, jackets, one missing glove', 'The cup is ready first'], 'Eating while the door is already open.', 'Try the first box at half price.'],
        [1, [1], 'The machine in the corridor', 'mofu', 'The vending machine at work, and what it costs by the first break.', 'One cup holds until the first long break.', 'This machine knows my name.', ['Five in the morning', 'The machine hums', 'The cup instead'], 'Walking past the machine at ten.', 'Take one to your next shift.'],
        [2, [0, 2], 'Seven things on a cup', 'tofu', 'Reading the whole list of ingredients while the cup gets ready.', 'Nothing in it needs explaining.', 'Let me read you my breakfast.', ['The office kettle', 'Reading the list in one breath', 'Done reading, done waiting'], 'The spoon goes in at the last word.', 'Read the front of the cup yourself.'],
    ];

    /** The finished English script: what is said and on the screen in each hook, then the lines. Numbers in digits, short words on the screen. */
    private const array ENGLISH = [
        'hooks' => [
            ['I have 90 seconds before the lift comes.', '90 seconds flat'],
            ['This is my whole breakfast.', 'Oats. Water. Done.'],
            ['It is 6:40 and only the kettle is awake.', null],
        ],
        'lines' => [
            'One cup has 14 grams of protein, from oats and peas.',
            'Pour in hot water, wait a minute and a half, stir.',
            'It is 11 o\'clock, and I have not thought about food once.',
            'The first box of 12 is half price. Try one.',
        ],
    ];

    private const array SLOVAK = [
        'hooks' => [
            ['Mám 90 sekúnd, kým príde výťah.', '90 sekúnd a hotovo'],
            ['Toto sú celé moje raňajky.', 'Ovos. Voda. Hotovo.'],
            ['Je 6:40 a hore je len kanvica.', null],
        ],
        'lines' => [
            'Jeden pohár má 14 gramov bielkovín, z ovsa a hrachu.',
            'Zaleješ horúcou vodou, počkáš minútu a pol, zamiešaš.',
            'Je 11 hodín a na jedlo som si ani raz nespomenula.',
            'Prvá škatuľa s 12 kusmi je za polovicu. Skús jednu.',
        ],
    ];

    private Pl73WalkSeeder $p73;

    private Agency $agency;

    private Brand $brand;

    private User $admin;

    private User $edna;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl92WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl92WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }
        $this->p73 = new Pl73WalkSeeder;
        $this->agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $this->admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $this->edna = $this->admin;   // no job is claimed here: the parameter of the shared helper only
        $this->brand = Brand::query()->where('agency_id', $this->agency->id)->where('name', Pl91WalkSeeder::BRAND)->firstOrFail();
        if (Wave::query()->withoutGlobalScopes()->where('brand_id', $this->brand->id)->where('name', self::NO_CONCEPTS)->exists()) {
            $this->flagOn();
            $this->say('PL-9.2 walk data is already there.');

            return;
        }

        $this->planned(self::NO_CONCEPTS);

        $this->creator(self::NO_SCRIPT, 'oat-nela', 'Nela New');

        ['wave' => $half, 'slot' => $slot] = $this->creator(self::HALF, 'oat-hugo', 'Hugo Half');
        $this->halfWritten($half, $this->script($half, $slot));

        ['wave' => $two, 'slot' => $slot] = $this->creator(self::TWO_LANGUAGES, 'oat-tina', 'Tina Twolang');
        $script = $this->script($two, $slot);
        $this->english($two, $script);
        $this->slovak($two, $script);
        $line = WaveScriptLine::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->skip(2)->firstOrFail();
        app(ScriptLineService::class)->update($this->brand, $two, $this->admin, $script->ulid, $line->ulid, ['texts' => ['sk' => self::BY_PERSON]], (int) $line->revision);

        ['wave' => $irish, 'slot' => $slot] = $this->creator(self::IRISH, 'oat-ivan', 'Ivan Irish', ['name' => 'Ireland', 'code' => 'IE', 'languages' => ['ga']]);
        $this->english($irish, $this->script($irish, $slot));

        ['wave' => $given, 'slot' => $slot] = $this->creator(self::GIVEN, self::GIVEN_CREATOR, 'Olga Given');
        $script = $this->script($given, $slot);
        $this->english($given, $script, ScriptTextOrigin::Ai);
        $this->slovak($given, $script);
        $this->give($given, $script, $slot);

        $this->flagOn();
        $this->say('PL-9.2 walk data: six more waves of "'.Pl91WalkSeeder::BRAND.'" (invented), Oat 7 to Oat 12. NO spending limit is set.');
    }

    /**
     * A wave with three USPs, three personas and all nine cells.
     *
     * @param  array{name: string, code: string, languages: list<string>}  $market
     * @return array{0: Wave, 1: array{campaign: Campaign, wave: Wave}, 2: string, 3: list<string>, 4: list<string>}
     */
    private function planned(string $name, array $market = ['name' => 'Slovakia', 'code' => 'SK', 'languages' => ['sk', 'hu']]): array
    {
        // The cache only, as in the PL-8 walk: the product's own rate limits must not refuse the seed.
        Artisan::call('cache:clear');
        $made = $this->p73->emptyWave($this->agency, $this->brand, $this->admin, $this->base(), $name, Pl91WalkSeeder::BRAND.' '.$name, $market);
        $wave = $made['wave'];
        $at = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $market['code'])->value('ulid');
        $usps = [];
        foreach (Pl91WalkSeeder::USPS as [$title, $explainer, $angle, $seed]) {
            $usps[] = (string) $this->strategy($wave, 'POST', 'usps', ['title' => $title, 'explainer' => $explainer, 'creative_angle' => $angle, 'copy_seed' => $seed])['data']['id'];
        }
        $personas = [];
        foreach (Pl91WalkSeeder::PERSONAS as [$title, $first, $pronoun, $summary, $job]) {
            $personas[] = (string) $this->strategy($wave, 'POST', 'personas', ['market' => $at, 'title' => $title, 'name' => $first, 'pronoun' => $pronoun, 'summary' => $summary, 'core_job' => $job])['data']['id'];
        }
        $this->strategy($wave, 'PUT', 'matrix/cells', ['market' => $at, 'cells' => array_map(
            static fn (array $c): array => ['persona' => $personas[$c[0]], 'usp' => $usps[$c[1]], 'level' => $c[2], 'message_line' => $c[3], 'rationale' => $c[4]],
            self::CELLS,
        )]);

        return [$wave, $made, $at, $usps, $personas];
    }

    /**
     * A planned wave with three concepts and one creator the client agreed to, without a script.
     *
     * @param  array{name: string, code: string, languages: list<string>}  $market
     * @return array{wave: Wave, slot: string}
     */
    private function creator(string $name, string $local, string $who, array $market = ['name' => 'Slovakia', 'code' => 'SK', 'languages' => ['sk', 'hu']]): array
    {
        [$wave, $made, $at, $usps, $personas] = $this->planned($name, $market);
        foreach (self::CONCEPTS as [$persona, $chips, $title, $stage, $angle, $message, $hook, $points, $payoff, $cta]) {
            $this->strategy($wave, 'POST', 'concepts', [
                'market' => $at, 'persona' => $personas[$persona], 'usps' => array_map(static fn (int $i): string => $usps[$i], $chips), 'title' => $title, 'funnel_stage' => $stage,
                'angle' => $angle, 'primary_message' => $message, 'hook' => $hook, 'key_points' => $points, 'payoff' => $payoff, 'cta' => $cta,
            ]);
        }
        $c = $this->p73->creatorUpTo('agreed', $this->agency, $this->brand, $this->admin, $this->edna, $this->base(), $made['campaign'], $wave, $local, $who, $market['code']);

        return ['wave' => $wave, 'slot' => (string) $c['slot']->ulid];
    }

    private function script(Wave $wave, string $slot): WaveScript
    {
        $script = app(ScriptService::class)->create($this->brand, $wave, $this->admin, $slot, SeedConcept::for(WaveCreator::withoutGlobalScopes()->where('ulid', $slot)->firstOrFail())->ulid);
        app(ScriptService::class)->updateBrief($this->brand, $wave, $this->admin, $script->ulid, ['angle' => 'A morning that is too short', 'setting' => 'A small kitchen, early light', 'duration_seconds' => 30], (int) $script->refresh()->brief_revision);

        return $script;
    }

    /** Two hooks and the first two of four lines by hand; the third hook and the last two lines are empty. */
    private function halfWritten(Wave $wave, WaveScript $script): void
    {
        $this->texts($wave, $script, 'en', ['hooks' => array_slice(self::ENGLISH['hooks'], 0, 2), 'lines' => array_slice(self::ENGLISH['lines'], 0, 2)], ScriptTextOrigin::Manual, lines: 4);
    }

    private function english(Wave $wave, WaveScript $script, ScriptTextOrigin $origin = ScriptTextOrigin::Manual): void
    {
        $this->texts($wave, $script, 'en', self::ENGLISH, $origin, lines: 4);
    }

    private function slovak(Wave $wave, WaveScript $script): void
    {
        $this->texts($wave, $script, 'sk', self::SLOVAK, ScriptTextOrigin::Ai);
    }

    /** @param array{hooks: list<array{string, string|null}>, lines: list<string>} $texts */
    private function texts(Wave $wave, WaveScript $script, string $language, array $texts, ScriptTextOrigin $origin, int $lines = 0): void
    {
        $hooks = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get();
        foreach ($texts['hooks'] as $i => [$audio, $overlay]) {
            $hook = $hooks[$i] ?? throw new RuntimeException('Pl92WalkSeeder: the script has fewer hooks than texts.');
            app(ScriptHookService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => [$language => $audio]] + ($overlay === null ? [] : ['overlay' => [$language => $overlay]])], (int) $hook->revision, $origin);
        }
        $query = static fn () => WaveScriptLine::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get();
        for ($n = $query()->count(); $n < $lines; $n++) {
            app(ScriptLineService::class)->add($this->brand, $wave, $this->admin, $script->ulid);
        }
        $all = $query();
        foreach ($texts['lines'] as $i => $text) {
            $line = $all[$i] ?? throw new RuntimeException('Pl92WalkSeeder: the script has fewer lines than texts.');
            $changes = ['texts' => [$language => $text]] + ($language === 'en' && $i === count(self::ENGLISH['lines']) - 1 ? ['cta' => true] : []);
            app(ScriptLineService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $line->ulid, $changes, (int) $line->revision, $origin);
        }
    }

    /** Sent to the client, approved, and given to the creator: both can read it, and neither is told where a text came from. */
    private function give(Wave $wave, WaveScript $script, string $slot): void
    {
        $version = app(ScriptVersionService::class)->send($this->brand, $wave, $this->admin, $script->ulid);
        app(ClientAnswerService::class)->script($this->brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($this->admin, 'The client said yes by phone (walk data).'));
        app(HandoffSendService::class)->send($this->brand, $wave, $this->agency, $this->admin, $slot, ['acknowledge_warnings' => true]);
        $this->p73->flagsOn();
        $market = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->value('ulid');
        foreach (['creators', 'scripts'] as $section) {
            $this->p73->request($this->admin, 'PUT', $this->url($wave).'/client-sharing/sections', ['section' => $section, 'market' => $market, 'shared' => true]);
        }
        $this->p73->request($this->admin, 'PUT', $this->url($wave)."/client-sharing/creators/{$slot}", ['put_forward' => true]);
    }

    private function url(Wave $wave): string
    {
        return "/api/v1/agencies/{$this->agency->ulid}/brands/{$this->brand->ulid}/waves/{$wave->ulid}";
    }

    private function base(): string
    {
        return "/api/v1/agencies/{$this->agency->ulid}/editing";
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function strategy(Wave $wave, string $method, string $path, array $body = []): array
    {
        return $this->p73->request($this->admin, $method, $this->url($wave)."/strategy/{$path}", $body);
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
