<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Database\Factories\AgencyFactory;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Enums\RelationshipStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\ClientAdConversation;
use App\Modules\Editing\Services\ClientAdDrafts;
use App\Modules\Editing\Services\ClientAdWall;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireComments;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\ClientFiles;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Portal\Services\ClientTeamService;
use App\Modules\Portal\Services\SeenRecorder;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ClientComments;
use App\Modules\Strategy\Services\ClientCommentService;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptLineService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\OnboardingScenes;
use Database\Seeders\Support\StagingRows;
use Database\Seeders\Support\WalkBytes;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use ReflectionProperty;
use RuntimeException;

/**
 * The picture user guide of the Production Line (`docs/user-guide/`): ONE invented example that goes from the first step to the
 * approved ad, built in named steps so that the guide photographs the same job as it moves (`walk:seed-guide --until=<step>`).
 *
 * Throwaway databases only: it refuses any environment but local and testing, the databases named "catalyst" and "catalyst_demo", and
 * any database whose name does not end in "_e2e" or "_test". It switches the PL flags on in THAT database only (Pedram's ruling R3 of
 * 2026-12-15: the agency's display name is "Catalyst" in the guide's own database; nothing is copied from any other database, and every
 * person, brand and wave is invented). No photo of a person: no avatar is set, so the apps show initials (ruling R4).
 *
 * The world: the agency "Catalyst" (Ada Admin, Max Manager, Sam Staff), the editor Edna Editor, the platform admin Pat Platform, the
 * invented brand Oatvane with its client person Vera Client, the wave "Oatvane Spring" (market Slovakia, script language Slovak), its
 * campaign for a wave, the creator Mira Novak with one script, and a second creator, Lena Varga, who accepted the campaign's invite.
 * A second wave, "Oatvane Summer" (Slovakia and Czechia, two personas in Slovakia, no campaign), exists from stage 03 on. From stage 04 on,
 * the USPs and Slovakia's personas, matrix and concepts of "Oatvane Spring" are shared with Oatvane's people, and Vera has answered.
 *
 * Every step is the product's own: the agency's and the editor's as real requests through the application kernel, the creator's
 * through her app's own calls, the brand's through the services the portal's controllers call, as Vera. No row is written directly.
 *
 * COPIED PARTS (ruling R5: no existing seeder or test changes; each copy says where it came from):
 * - `creator()` from `Pl32WalkSeeder::creator()` (the guide's own e-mail domain);
 * - `wave()` from `Pl73WalkSeeder::emptyWave()` (the campaign is made "for a wave", and the wave has the guide's name);
 * - `fillFootage()` and `clips()` from `Pl73WalkSeeder` (private there);
 * - `send()`, `items()`, `decide()`, `clientComment()`, `wall()`, `asPortal()`, `request()`, `breathe()` from `Pl8WalkSeeder` (private there; the
 *   client-batch helpers);
 * - the steps `stepScripts()` to `stepBatch()` follow `Pl73WalkSeeder::creatorUpTo()`, with Vera answering for herself instead of the
 *   agency recording it;
 * - `CELLS`, `CONCEPTS`, `ENGLISH` and `SLOVAK` from `Pl92WalkSeeder` (private there); the USPs and personas are `Pl91WalkSeeder::USPS` and
 *   `::PERSONAS` (public);
 * - `ANSWERS` from `Pl91WalkSeeder::ANSWERS` (private there): its answers of the first five sections, with Vera's guide address, and two
 *   answers of the guide's own (`signoff_contacts`, `finance_contact`); its history, proof and access answers are left out (stage 01);
 * - `clientUpload()` from `Support\OnboardingScenes::filesUpload()` (private there: the portal Files page's three calls);
 * - `pictureBytes()` from `Pl23WalkSeeder::imageBytes()` (private there), PNG only, one colour (stage 03's concept picture).
 * Shared public helpers are called, not copied: `Pl73WalkSeeder::request()`, `flagsOn()`, `upload()`, `current()`, `adIds()`, `decide()`
 * (the agency's), `comment()`, `rect()`, `approveClips()`, `job()`; `Support\OnboardingScenes::clientFile()` and `putPart()`;
 * `Support\WalkBytes::pdf()`.
 */
final class GuideWalkSeeder extends Seeder
{
    public const string DOMAIN = '@guide.example.test';

    public const string AGENCY_SLUG = 'guide-catalyst';

    public const string AGENCY = 'Catalyst';

    public const string ADA = 'ada'.self::DOMAIN;

    public const string MAX = 'max'.self::DOMAIN;

    public const string SAM = 'sam'.self::DOMAIN;

    public const string PAT = 'pat'.self::DOMAIN;

    public const string EDNA = 'edna'.self::DOMAIN;

    public const string MIRA = 'mira'.self::DOMAIN;

    public const string VERA = 'vera@oatvane.example.test';

    /** Oatvane's other people (stage 01), all invented: Theo and Ivo added by Ada, Una added by Vera; Ivo has left Oatvane. */
    public const string THEO = 'theo@oatvane.example.test';

    public const string UNA = 'una@oatvane.example.test';

    public const string IVO = 'ivo@oatvane.example.test';

    public const string BRAND = 'Oatvane';

    public const string WAVE = 'Oatvane Spring';

    public const string BATCH = 'Mira · first look';

    /** The second creator of the wave's campaign (stage 02): invited with Mira, and she has accepted. Invented. */
    public const string LENA = 'Lena Varga';

    /** Oatvane's second wave (stage 03, 03-07): Slovakia and Czechia, personas in Slovakia only. No campaign, no USPs. */
    public const string SUMMER = 'Oatvane Summer';

    /** The audience title above the USP cards (stage 03, 03-01 and 03-04). */
    public const string AUDIENCE = 'People who leave home before half past seven';

    /**
     * The hand-written angle of stage 03 (03-05, 03-10): persona SK3 ("The desk starter") on the first USP ("Warm in ninety seconds"),
     * written before the matrix; the matrix line of that cell (CELLS, "The office kettle is all you need.") says something else.
     */
    public const array HAND_ANGLE = [2, 0, 'Breakfast at the desk, before the first e-mail is opened.'];

    /** The first concept's reference link (03-11, 03-13): title, address (an invented, reserved address). */
    public const array LINK = ['Kettle race, the timing', 'https://moodboard.example.test/oatvane/kettle-race'];

    /** The first concept's reference picture: its invented file name (the picture is drawn by pictureBytes()). */
    public const string PICTURE = 'kettle-race-moodboard.png';

    /** The matrix notes (03-14), in the order they are written: Ada, Max, Ada's reply to Max, Sam. */
    public const array NOTES = [
        'The order of the matrix follows the questionnaire: the time of the morning first, the ingredients last.',
        'SK2, Priority on "Full until lunch": can we promise five hours to someone who starts at five?',
        'Yes. Vera\'s answers say five hours, and the cup has 14 grams of protein.',
        'SK3 has a hand-written angle on "Warm in ninety seconds" that says something else than the matrix. Which line do we keep?',
    ];

    /**
     * What Vera writes in the portal at stage 04 (04-06 to 04-10) and Ada's answer (04-10): the reason of her request for changes on
     * Slovakia's matrix, her comment on the USPs, and Ada's reply to it.
     */
    public const array CLIENT_SAYS = [
        'matrix' => 'For the early shift worker, warm food matters more than lunch: please make "Warm in ninety seconds" the Priority for SK2.',
        'usps' => 'Can "Full until lunch" be said safely? Some of our customers have lunch at two.',
        'reply' => 'Yes: the videos only show eleven o\'clock, as the explainer says. We never name a later hour.',
    ];

    /** The steps the seeder can bring the example to, in order; each is the state the pictures of a part of the guide need. */
    public const array STEPS = ['onboarding', 'wave', 'strategy', 'shared', 'scripts', 'brief', 'job', 'batch'];

    /**
     * The wave's tracker as Ada plans it (stage 02), by step key: owner (null: as provisioned, the Client on the client steps),
     * start and due date in days from today, and the status set by hand (null: as provisioned). The kick-off call is done; the stills shot list is
     * in progress and two days late, which makes its stream "Delayed" and the wave "At risk". The six strategy steps (USPs to
     * Scripts) get no status here: their state comes from the strategy itself (stage 03 on).
     */
    private const array STEP_PLAN = [
        'ugc.kick_off_call' => ['ada', -7, -5, 'done'],
        'ugc.usps' => ['max', -2, 5, null],
        'ugc.personas' => ['max', 1, 9, null],
        'ugc.matrix' => ['ada', 6, 14, null],
        'ugc.concepts' => ['ada', 10, 20, null],
        'ugc.creators' => ['sam', 6, 24, null],
        'ugc.scripts' => ['ada', 20, 30, null],
        'ugc.footage_received' => ['sam', 31, 42, null],
        'ugc.editing' => ['max', 42, 52, null],
        'ugc.internal_review' => ['ada', 52, 56, null],
        'ugc.editing_feedback_1' => ['max', 56, 58, null],
        'ugc.editing_feedback_2' => ['max', 59, 61, null],
        'ugc.client_approval' => [null, 61, 63, null],
        'statics.brief_references' => ['sam', -4, 2, 'in_progress'],
        'statics.design_v1' => ['sam', 3, 8, null],
        'statics.internal_review' => ['max', 9, 11, null],
        'statics.client_feedback' => [null, 12, 15, null],
        'statics.final_export' => ['sam', 16, 20, null],
        'stills.shot_list' => ['max', -8, -2, 'in_progress'],
        'stills.shoot_prep' => ['max', 9, 15, null],
        'stills.shoot_day' => ['max', 21, 21, null],
        'stills.retouching_selects' => ['sam', 22, 28, null],
        'stills.internal_review' => ['ada', 29, 31, null],
        'stills.client_approval' => [null, 32, 35, null],
    ];

    /** persona, USP, level, message line, why: all nine cells (copied from Pl92WalkSeeder::CELLS) */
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

    /** persona, USPs, title, stage, angle, message, hook, points, payoff, call (the first two of Pl92WalkSeeder::CONCEPTS) */
    private const array CONCEPTS = [
        [0, [0, 1], 'The kettle race', 'tofu', 'A race between the kettle and two pairs of small shoes.', 'Breakfast fits into the time the shoes take.', 'I have until the kettle clicks off.', ['The kettle goes on', 'Shoes, jackets, one missing glove', 'The cup is ready first'], 'Eating while the door is already open.', 'Try the first box at half price.'],
        [1, [1], 'The machine in the corridor', 'mofu', 'The vending machine at work, and what it costs by the first break.', 'One cup holds until the first long break.', 'This machine knows my name.', ['Five in the morning', 'The machine hums', 'The cup instead'], 'Walking past the machine at ten.', 'Take one to your next shift.'],
    ];

    /** Mira's script in English: what is said and on the screen in each hook, then the lines (copied from Pl92WalkSeeder::ENGLISH) */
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

    /** The same script in Slovak (copied from Pl92WalkSeeder::SLOVAK). */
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

    /**
     * Vera's answers of the onboarding questionnaire, key => value: the business, goals, audience, voice and product sections of
     * Pl91WalkSeeder::ANSWERS (copied), with Vera's guide address, plus the sign-off and finance contacts (the guide's own). The goals
     * section keeps its spend range open, and the history, proof and access sections are empty: the questionnaire is partly answered.
     */
    private const array ANSWERS = [
        'contact_primary' => ['rows' => [['name' => 'Vera Client', 'role' => 'Marketing lead', 'email' => self::VERA]]],
        'signoff_contacts' => ['rows' => [
            ['name' => 'Vera Client', 'role' => 'Marketing lead', 'email' => self::VERA],
            ['name' => 'Theo Client', 'role' => 'Head of sales', 'email' => self::THEO],
        ]],
        'finance_contact' => ['rows' => [['name' => 'Theo Client', 'role' => 'Head of sales', 'email' => self::THEO]]],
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
    ];

    /** Set by the command: the step the example is brought to (the state its pictures need). */
    public static string $until = 'batch';

    private Pl73WalkSeeder $p73;

    private Agency $agency;

    private Brand $brand;

    private User $admin;

    private User $edna;

    private string $base;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('GuideWalkSeeder is only allowed in local and testing environments.');
        }
        $db = (string) DB::connection()->getDatabaseName();
        if (in_array($db, ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('GuideWalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }
        if (! app()->environment('testing') && ! str_ends_with($db, '_e2e') && ! str_ends_with($db, '_test')) {
            throw new RuntimeException('GuideWalkSeeder runs only on a throwaway database whose name ends in "_e2e" or "_test".');
        }
        if (! in_array(self::$until, self::STEPS, true)) {
            throw new RuntimeException('GuideWalkSeeder: no step "'.self::$until.'"; the steps are '.implode(', ', self::STEPS).'.');
        }

        $this->p73 = new Pl73WalkSeeder;
        $this->world();
        $reached = $this->reached();
        $until = (int) array_search(self::$until, self::STEPS, true);
        foreach (self::STEPS as $i => $step) {
            if ($i <= $reached || $i > $until) {
                continue;
            }
            $this->breathe();
            match ($step) {
                'onboarding' => $this->stepOnboarding(),
                'wave' => $this->stepWave(),
                'strategy' => $this->stepStrategy(),
                'shared' => $this->stepShared(),
                'scripts' => $this->stepScripts(),
                'brief' => $this->stepBrief(),
                'job' => $this->stepJob(),
                'batch' => $this->stepBatch(),
            };
            $this->say("Guide: the example is at the step \"{$step}\".");
        }
        $this->flagOn();
        if ($reached >= $until) {
            $this->say('Guide: the example was already at the step "'.(self::STEPS[$reached] ?? 'none').'"; nothing moved.');
        }
    }

    /**
     * The ids the guide's pictures need, by name. Null where the example has not got there yet.
     *
     * @return array<string, string|null>
     */
    public static function ids(): array
    {
        $agency = Agency::query()->where('slug', self::AGENCY_SLUG)->first();
        $brand = $agency === null ? null : Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('name', self::BRAND)->first();
        $wave = $brand === null ? null : Wave::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('name', self::WAVE)->first();
        $slot = $wave === null ? null : self::slotOf($wave);
        $script = $slot === null ? null : WaveScript::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->first();
        $assignment = $slot === null || $wave === null ? null : CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $wave->campaign_id)->where('creator_id', $slot->creator_id)->first();
        $brief = $slot === null ? null : HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->first();
        $job = $brief === null ? null : EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->orderBy('id')->first();
        $batch = $wave === null ? null : ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->first();
        $item = $batch === null ? null : ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereNull('superseded_at')->orderBy('id')->first();
        $summer = $brand === null ? null : Wave::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('name', self::SUMMER)->first();

        return [
            'agency' => $agency?->ulid, 'brand' => $brand?->ulid, 'portal_key' => $brand === null ? null : BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->value('public_key'),
            'wave' => $wave?->ulid, 'campaign' => $wave === null ? null : Campaign::query()->withoutGlobalScopes()->whereKey($wave->campaign_id)->value('ulid'),
            'slot' => $slot?->ulid, 'script' => $script?->ulid, 'assignment' => $assignment?->ulid, 'job' => $job?->ulid, 'batch' => $batch?->ulid, 'item' => $item?->ulid,
            // Stage 03: the second wave and its Czech market (03-07).
            'summer' => $summer?->ulid, 'summer_cz' => $summer === null ? null : WaveMarket::withoutGlobalScopes()->where('wave_id', $summer->id)->where('code', 'CZ')->value('ulid'),
            // Stage 04: the first wave's market Slovakia (the portal's addresses of the per-market sections).
            'market' => $wave === null ? null : WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid'),
        ];
    }

    /** The agency, its people, the editor, the platform admin, the brand and its client person. Once. */
    private function world(): void
    {
        $agency = Agency::query()->where('slug', self::AGENCY_SLUG)->first();
        if ($agency === null) {
            $agency = AgencyFactory::new()->createOne(['name' => self::AGENCY, 'slug' => self::AGENCY_SLUG, 'country_code' => 'SK']);
            $pw = Hash::make(Str::random(40));
            User::factory()->agencyAdmin($agency)->create(['email' => self::ADA, 'name' => 'Ada Admin', 'password' => $pw]);
            User::factory()->agencyManager($agency)->create(['email' => self::MAX, 'name' => 'Max Manager', 'password' => $pw]);
            User::factory()->agencyStaff($agency)->create(['email' => self::SAM, 'name' => 'Sam Staff', 'password' => $pw]);
            User::factory()->platformAdmin()->create(['email' => self::PAT, 'name' => 'Pat Platform', 'password' => $pw]);
            // As Pl71WalkSeeder::editor(): the editor's account and membership the way staging rows make them.
            StagingRows::user(self::EDNA, 'Edna Editor', $pw, UserType::AgencyUser, $agency, AgencyRole::AgencyEditor);
        }
        $this->agency = $agency;
        $this->admin = User::query()->where('email', self::ADA)->firstOrFail();
        $this->edna = User::query()->where('email', self::EDNA)->firstOrFail();
        $this->base = "/api/v1/agencies/{$agency->ulid}/editing";
        $this->flagOn();

        $brand = Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('name', self::BRAND)->first();
        if ($brand === null) {
            $brand = Brand::factory()->forAgency($agency->id)->create([
                'name' => self::BRAND, 'slug' => 'guide-oatvane', 'color' => 'orange', 'industry' => 'food', 'logo_path' => null,
                'website_url' => 'https://oatvane.example.test',
                'description' => 'Oatvane makes a warm oat breakfast in a paper cup. Pour in hot water, wait ninety seconds, eat. An invented brand.',
            ]);
            app(TenancyContext::class)->runAs($agency->id, function () use ($brand): void {
                app(BrandPortalAddress::class)->ensure($brand);
                app(ClientPeopleService::class)->add($this->agency, $brand, $this->admin, 'Vera Client', self::VERA);
            });
        }
        $this->brand = $brand;
    }

    /** How far the example is: the index in STEPS of the last step whose state exists (-1 for none). */
    private function reached(): int
    {
        $ids = self::ids();

        $briefed = $ids['slot'] !== null && HandoffBrief::query()->withoutGlobalScopes()
            ->where('wave_creator_id', WaveCreator::query()->withoutGlobalScopes()->where('ulid', $ids['slot'])->value('id'))->exists();
        $assigned = $ids['job'] !== null && EditingJob::query()->withoutGlobalScopes()->where('ulid', $ids['job'])->whereNotNull('editor_user_id')->exists();

        $at = match (true) {
            $ids['batch'] !== null => 'batch',
            $assigned => 'job',
            $briefed => 'brief',
            $ids['script'] !== null => 'scripts',
            $ids['wave'] !== null && WaveClientShare::query()->withoutGlobalScopes()->where('wave_id', Wave::query()->withoutGlobalScopes()->where('ulid', $ids['wave'])->value('id'))->exists() => 'shared',
            $ids['wave'] !== null && WaveUsp::query()->withoutGlobalScopes()->where('wave_id', Wave::query()->withoutGlobalScopes()->where('ulid', $ids['wave'])->value('id'))->exists() => 'strategy',
            $ids['wave'] !== null => 'wave',
            User::query()->where('email', self::MIRA)->exists() => 'onboarding',
            default => null,
        };

        return $at === null ? -1 : (int) array_search($at, self::STEPS, true);
    }

    // ---- Stage 00 and 01: the people, the client portal and the onboarding questionnaire ----------------------------------------

    /**
     * Oatvane's people, the onboarding questionnaire sent and partly answered by Vera, a question with Ada's comment and Vera's reply, two
     * file requests (one answered by Vera's file with a note, one open), Vera's other file and the agency's brief. Nobody signs in here:
     * "Active" and a last sign-in come only from a real code sign-in, which the pictures make (stage 01, apps/main/tools/user-guide).
     * The question "What worked best" stays empty: the picture of two people answering it at once (01-10) is made on the page itself.
     */
    private function stepOnboarding(): void
    {
        // Ada gives two more of Oatvane's people access. Ivo has left Oatvane, so Ada takes his access away again (his row then offers
        // "Give access back" and "Delete person"). Vera adds a colleague herself, in the portal's Team page: "Added by client".
        $people = $this->brandUrl().'/client-access/people';
        $this->request($this->admin, 'POST', $people, ['name' => 'Theo Client', 'email' => self::THEO]);
        $ivo = (string) $this->request($this->admin, 'POST', $people, ['name' => 'Ivo Client', 'email' => self::IVO])['data']['id'];
        $this->request($this->admin, 'DELETE', "{$people}/{$ivo}/access", []);
        $vera = $this->vera();
        $theo = $this->person(self::THEO);
        $this->asClient(static fn () => app(ClientTeamService::class)->invite($vera, 'Una Client', self::UNA));

        // The agency's own file for the brand: the brief, by the brand page's three calls (Client files, "Upload files").
        $this->agencyFile('oatvane-brief.pdf', 'brief');

        // The questionnaire goes to Oatvane's people, with the kick-off booking link and the brand's own contacts the client sees.
        $this->request($this->admin, 'POST', $this->brandUrl().'/questionnaire/send', []);
        $this->request($this->admin, 'PUT', $this->brandUrl().'/client-settings/booking-link', ['booking_url' => 'https://meet.example.test/catalyst/oatvane-kick-off']);
        $this->request($this->admin, 'PUT', $this->brandUrl().'/client-settings/contacts', ['meta_partner_id' => '7700112233', 'design_contact_email' => 'design'.self::DOMAIN]);

        // Vera answers most of the first five sections and sends the brand guidelines as a file; Theo answers the return-on-ad-spend
        // target ("Also answered by Theo Client" on the goals section), as the questionnaire page saves them.
        $this->asClient(static function () use ($vera, $theo): void {
            $answers = app(QuestionnaireService::class);
            foreach (self::ANSWERS as $key => $value) {
                $answers->answer($vera, $key, $value, 0);
            }
            $answers->answer($theo, 'roas_target', ['number' => 3], 0);
            (new OnboardingScenes)->clientFile($vera, 'guidelines_file');
        });

        // Ada asks about one answer; Vera replies in the same thread.
        $root = (string) $this->request($this->admin, 'POST', $this->brandUrl().'/questionnaire/questions/cpa_target/comments', [
            'body' => 'Is the 14 euro for a first order, or for a new subscription?', 'request_id' => (string) Str::uuid(),
        ])['data']['id'];
        $this->asClient(function () use ($vera, $root): void {
            $q = app(QuestionnaireService::class)->forBrand($this->brand->id) ?? throw new RuntimeException('GuideWalkSeeder: the questionnaire was not sent.');
            app(QuestionnaireComments::class)->post($q, 'cpa_target', 'For a first order. A new subscription is worth about three orders to us.', ClientActor::client($vera->id, $vera), $root, (string) Str::uuid());
        });

        // Ada asks for two files; Vera sends the logo for the first, with a note, and her price list on its own. The photos stay open.
        $logo = (string) $this->request($this->admin, 'POST', $this->brandUrl().'/file-requests', ['title' => 'Logo files'])['data']['id'];
        $this->request($this->admin, 'POST', $this->brandUrl().'/file-requests', ['title' => 'Product photos']);
        $this->asClient(function () use ($vera, $logo): void {
            $this->clientUpload($vera, 'oatvane-logo.pdf', $logo, 'The logo on white and on dark. The vector files follow next week.');
            $this->clientUpload($vera, 'oatvane-price-list.pdf', null, null);
        });

        // Mira is on the agency's roster from the start, so the creator's frame picture (00-02) has her app to show. Last: her account
        // is how the next run knows that this step is done (reached()).
        $this->creator('mira', 'Mira Novak');
    }

    // ---- Stage 02: the wave and its campaign ---------------------------------------------------------------------------------

    /**
     * The wave "Oatvane Spring" and its campaign for a wave, as stage 02 photographs them: every step of the wave's tracker with an
     * owner and dates (the kick-off call done, the stills shot list two days late, so the wave reads "At risk"), the campaign's
     * nine-column board, Mira invited (stepScripts() finds her assignment and does not invite her again), and a second creator, Lena
     * Varga, invited and accepted. By the product's own calls: the wave page's tracker read and its sync, the step dialog's PATCH,
     * the Board tab's read, the agency's invite, and Lena's accept in her app. Nobody is moved on the board: the wave link stays
     * unlocked (stage 02 shows Change and Unlink).
     */
    private function stepWave(): void
    {
        $wave = $this->wave();
        $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);

        // The wave page reads its tracker; a wave made without its steps says sync.needed, and the page asks for the sync, which
        // gives the wave its 24 ready-made steps.
        $tracker = $this->request($this->admin, 'GET', $this->url($wave).'/tracker', []);
        if (($tracker['data']['attributes']['sync']['needed'] ?? false) === true) {
            $tracker = $this->request($this->admin, 'POST', $this->url($wave).'/tracker/sync', []);
        }
        // "Today" as the tracker counts it for Ada (her own day), so the dates below read the same on her page.
        $today = CarbonImmutable::parse((string) $tracker['data']['attributes']['today']);
        $steps = [];
        foreach ($tracker['data']['attributes']['steps'] as $step) {
            $steps[(string) $step['attributes']['key']] = (string) $step['id'];
        }
        $owners = [];
        foreach (['ada' => self::ADA, 'max' => self::MAX, 'sam' => self::SAM] as $who => $email) {
            $owners[$who] = (string) User::query()->where('email', $email)->value('ulid');
        }
        // Each step as Ada sets it in the step dialog: only what changes is sent. The client-owned steps keep "Client".
        foreach (self::STEP_PLAN as $key => [$who, $starts, $due, $status]) {
            $body = ['starts_on' => $today->addDays($starts)->toDateString(), 'due_on' => $today->addDays($due)->toDateString()];
            if ($who !== null) {
                $body['owner'] = $owners[$who];
            }
            if ($status !== null) {
                $body['status'] = $status;
            }
            $id = $steps[$key] ?? throw new RuntimeException("GuideWalkSeeder: the wave has no step {$key}.");
            $this->request($this->admin, 'PATCH', $this->url($wave)."/steps/{$id}", $body);
        }

        // The campaign page's Board tab: its first read makes the board (nine columns, for a wave).
        $campaignUrl = "/api/v1/agencies/{$this->agency->ulid}/campaigns/{$campaign->ulid}";
        $this->request($this->admin, 'GET', "{$campaignUrl}/board", []);

        // Ada invites Mira (as stepScripts() would, with the same fee) and Lena, a second creator of the roster; Lena accepts in her app.
        // Mira has not answered yet: her card says Invited, Lena's "Accepted invite". Both cards stay in the Invited column.
        $mira = Creator::query()->withoutGlobalScopes()->where('user_id', User::query()->where('email', self::MIRA)->value('id'))->firstOrFail();
        $this->request($this->admin, 'POST', "{$campaignUrl}/assignments", ['creator_id' => $mira->ulid, 'agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR']);
        $lena = $this->creator('lena', self::LENA);
        $invite = $this->request($this->admin, 'POST', "{$campaignUrl}/assignments", ['creator_id' => $lena->ulid, 'agreed_fee_minor_units' => 85_000, 'agreed_fee_currency' => 'EUR']);
        $this->p73->request(User::query()->findOrFail($lena->user_id), 'POST', '/api/v1/creators/me/assignments/'.(string) $invite['data']['id'].'/accept');
        $this->flagOn();
    }

    // ---- Stage 03: the strategy ----------------------------------------------------------------------------------------------

    /**
     * The strategy of "Oatvane Spring" as stage 03 photographs it, by the strategy pages' own calls as Ada (and Max and Sam for their
     * notes): three USPs with the audience title above them; three personas in Slovakia; a hand-written angle of SK3 on the first USP,
     * written BEFORE the matrix, so the matrix line of that cell says something else and the cell offers "Use the matrix line" (03-10);
     * the nine cells; two concepts, the first with a reference link and a picture (03-11, 03-13); the matrix's internal notes by Ada,
     * Max and Sam, with Ada's reply to Max (03-14). Then a second wave, "Oatvane Summer", in Slovakia and Czechia with personas in
     * Slovakia only, so "Copy from…" in Czechia has something to copy (03-07). Nothing is marked complete and nothing is shared.
     */
    private function stepStrategy(): void
    {
        $wave = $this->theWave();
        $at = $this->market($wave);
        $usps = [];
        foreach (Pl91WalkSeeder::USPS as [$title, $explainer, $angle, $seed]) {
            $usps[] = (string) $this->strategy($wave, 'POST', 'usps', ['title' => $title, 'explainer' => $explainer, 'creative_angle' => $angle, 'copy_seed' => $seed])['data']['id'];
        }
        // The pencil above the USP cards (03-04): the people the selling points speak to.
        $this->strategy($wave, 'PATCH', 'audience-title', ['usp_audience_title' => self::AUDIENCE]);
        $personas = [];
        foreach (Pl91WalkSeeder::PERSONAS as [$title, $first, $pronoun, $summary, $job]) {
            $personas[] = (string) $this->strategy($wave, 'POST', 'personas', ['market' => $at, 'title' => $title, 'name' => $first, 'pronoun' => $pronoun, 'summary' => $summary, 'core_job' => $job])['data']['id'];
        }
        // "Add angle from USPs" on SK3's card, before the matrix: once a cell has a line, a synced angle exists and a hand one is refused.
        [$p, $u, $text] = self::HAND_ANGLE;
        $this->strategy($wave, 'POST', "personas/{$personas[$p]}/angles", ['usp' => $usps[$u], 'explanation' => $text]);
        $this->strategy($wave, 'PUT', 'matrix/cells', ['market' => $at, 'cells' => array_map(
            static fn (array $c): array => ['persona' => $personas[$c[0]], 'usp' => $usps[$c[1]], 'level' => $c[2], 'message_line' => $c[3], 'rationale' => $c[4]],
            self::CELLS,
        )]);
        $concepts = [];
        foreach (self::CONCEPTS as [$persona, $chips, $title, $stage, $angle, $message, $hook, $points, $payoff, $cta]) {
            $concepts[] = (string) $this->strategy($wave, 'POST', 'concepts', [
                'market' => $at, 'persona' => $personas[$persona], 'usps' => array_map(static fn (int $i): string => $usps[$i], $chips), 'title' => $title, 'funnel_stage' => $stage,
                'angle' => $angle, 'primary_message' => $message, 'hook' => $hook, 'key_points' => $points, 'payoff' => $payoff, 'cta' => $cta,
            ])['data']['id'];
        }
        // The first concept's references, by its card's "Link" and "Image" (an invented picture, drawn here: no photo of anyone).
        $this->strategy($wave, 'POST', "concepts/{$concepts[0]}/links", ['title' => self::LINK[0], 'url' => self::LINK[1]]);
        $this->conceptPicture($wave, $concepts[0], self::PICTURE);

        // The matrix's notes, as each of them adds one in the sheet ("Notes" on the matrix); Ada answers Max's under it.
        $max = User::query()->where('email', self::MAX)->firstOrFail();
        $sam = User::query()->where('email', self::SAM)->firstOrFail();
        $notes = $this->url($wave).'/strategy/notes';
        $this->request($this->admin, 'POST', $notes, ['step' => 'matrix', 'market' => $at, 'body' => self::NOTES[0]]);
        $asked = (string) $this->request($max, 'POST', $notes, ['step' => 'matrix', 'market' => $at, 'body' => self::NOTES[1]])['data']['id'];
        $this->request($this->admin, 'POST', "{$notes}/{$asked}/replies", ['body' => self::NOTES[2]]);
        $this->request($sam, 'POST', $notes, ['step' => 'matrix', 'market' => $at, 'body' => self::NOTES[3]]);

        // The second wave (03-07), as the New wave window makes it: no campaign, "Start fresh"; then two personas in Slovakia only.
        $created = $this->request($this->admin, 'POST', $this->brandUrl().'/waves', [
            'name' => self::SUMMER, 'go_live_on' => CarbonImmutable::today()->addDays(160)->toDateString(),
            'markets' => [['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']], ['name' => 'Czechia', 'code' => 'CZ', 'countries' => ['CZ']]],
        ]);
        $summer = Wave::query()->withoutGlobalScopes()->where('ulid', (string) $created['data']['id'])->firstOrFail();
        foreach (array_slice(Pl91WalkSeeder::PERSONAS, 0, 2) as [$title, $first, $pronoun, $summary, $job]) {
            $this->strategy($summer, 'POST', 'personas', ['market' => $this->market($summer), 'title' => $title, 'name' => $first, 'pronoun' => $pronoun, 'summary' => $summary, 'core_job' => $job]);
        }
        $this->flagOn();
    }

    // ---- Stage 04: the strategy is shared with Vera, who answers ---------------------------------------------------------------

    /**
     * The strategy of "Oatvane Spring" as stage 04 photographs it. Ada shares the USPs (the whole wave) and Slovakia's personas, matrix
     * and concepts, and ticks (puts forward) both concepts, by the share sheet's own calls; nobody is notified (the sheet's "Notify
     * client" is photographed, never pressed). Then Vera, in the portal, by the services its controllers call: she asks for changes on
     * Slovakia's matrix with a reason (which becomes the first comment of the matrix's thread), writes a comment on the USPs, and
     * approves concept 1; concept 2 waits, so her Home reads "Approve 1 item in Oatvane Spring". Ada answers Vera's USP comment from
     * the strategy page's client strip. Last, Vera's reads of the four sections (the seen record the portal's data routes write): AFTER
     * Ada's reply, so the reply is older than her last visit and the portal shows no "New" mark, whenever the pictures are taken.
     */
    private function stepShared(): void
    {
        $wave = $this->theWave();
        $sk = $this->market($wave);
        foreach ([['usps', null], ['personas', $sk], ['matrix', $sk], ['concepts', $sk]] as [$section, $market]) {
            $this->request($this->admin, 'PUT', $this->url($wave).'/client-sharing/sections', ['section' => $section, 'market' => $market, 'shared' => true]);
        }
        $concepts = WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->pluck('ulid', 'title')->all();
        $this->thumbnailsMade($wave);
        foreach ($concepts as $ulid) {
            $this->request($this->admin, 'PUT', $this->url($wave)."/client-sharing/concepts/{$ulid}", ['put_forward' => true]);
        }
        $first = (string) ($concepts[self::CONCEPTS[0][2]] ?? throw new RuntimeException('GuideWalkSeeder: the first concept is missing.'));

        $vera = $this->vera();
        $usps = $this->asClient(function () use ($wave, $sk, $first, $vera): string {
            $as = ClientActor::client($vera->id, $vera);
            $hash = (string) app(SharedWaveView::class)->sectionHash($wave, 'matrix', $sk);
            app(ClientAnswerService::class)->section($this->brand, $wave, 'matrix', $sk, $hash, 'changes_requested', $as, self::CLIENT_SAYS['matrix'], (string) Str::uuid());
            $anchor = ClientComments::resolveAnchor($wave, ['kind' => 'section', 'section' => 'usps']) ?? throw new RuntimeException('GuideWalkSeeder: the USPs are not shared.');
            $comment = app(ClientCommentService::class)->post($this->brand, $wave, $anchor, self::CLIENT_SAYS['usps'], $as, (string) Str::uuid());
            $concept = WaveConcept::query()->where('wave_id', $wave->id)->where('ulid', $first)->firstOrFail();
            $copy = (int) (ConceptVersions::latest($concept)->number ?? throw new RuntimeException('GuideWalkSeeder: the first concept has no copy.'));
            app(ClientAnswerService::class)->concept($this->brand, $wave, $first, $copy, 'approved', $as, null, (string) Str::uuid());

            return (string) $comment->ulid;
        });
        $this->request($this->admin, 'POST', $this->url($wave)."/strategy/client-comments/{$usps}/replies", ['body' => self::CLIENT_SAYS['reply'], 'request_id' => (string) Str::uuid()]);

        $this->asClient(static function () use ($wave, $sk, $vera): void {
            foreach ([[ShareSection::Usps, null], [ShareSection::Personas, $sk], [ShareSection::Matrix, $sk], [ShareSection::Concepts, $sk]] as [$section, $market]) {
                app(SeenRecorder::class)->record($vera, $wave, $section, $market);
            }
        });
        $this->flagOn();
    }

    // ---- Stage 05: Mira joins the wave, and her script is written ----------------------------------------------------------

    private function stepScripts(): void
    {
        $wave = $this->theWave();
        $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);
        $creator = Creator::query()->withoutGlobalScopes()->where('user_id', User::query()->where('email', self::MIRA)->value('id'))->firstOrFail();
        // As Pl73WalkSeeder::creatorUpTo(): invited to the campaign (unless an earlier step did), put in the wave's market, and she accepts
        // in her app.
        if (! CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->exists()) {
            $this->p73->request($this->admin, 'POST', "/api/v1/agencies/{$this->agency->ulid}/campaigns/{$campaign->ulid}/assignments", ['creator_id' => $creator->ulid, 'agreed_fee_minor_units' => 90_000, 'agreed_fee_currency' => 'EUR']);
        }
        // Mira films for the first persona, "The parent out of the door": her script's brief pulls the persona and its USPs from it.
        $persona = (string) WavePersona::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->value('ulid');
        app(WaveCreatorService::class)->add($this->brand, $wave, $this->admin, $this->market($wave), [$creator->ulid], $persona);
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
        $this->p73->request(User::query()->findOrFail($creator->user_id), 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept");
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: Mira is not in the wave.');

        $script = app(ScriptService::class)->create($this->brand, $wave, $this->admin, $slot->ulid);
        app(ScriptService::class)->updateBrief($this->brand, $wave, $this->admin, $script->ulid, ['angle' => 'A morning that is too short', 'setting' => 'A small kitchen, early light', 'duration_seconds' => 30], (int) $script->refresh()->brief_revision);
        $this->texts($wave, $script);
        $this->flagOn();
    }

    // ---- Stage 06 and 07: Vera approves Mira and her script; the brief goes to Mira ------------------------------------------

    private function stepBrief(): void
    {
        $wave = $this->theWave();
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: no creator in the wave.');
        $market = $this->market($wave);
        foreach (['creators', 'scripts'] as $section) {
            $this->p73->request($this->admin, 'PUT', $this->url($wave).'/client-sharing/sections', ['section' => $section, 'market' => $market, 'shared' => true]);
        }
        $this->p73->request($this->admin, 'PUT', $this->url($wave)."/client-sharing/creators/{$slot->ulid}", ['put_forward' => true]);
        $vera = $this->vera();
        app(ClientAnswerService::class)->creator($this->brand, $wave, $slot->ulid, 'approved', ClientActor::client($vera->id, $vera), null, (string) Str::uuid());
        $script = WaveScript::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        $version = app(ScriptVersionService::class)->send($this->brand, $wave, $this->admin, $script->ulid);
        $this->flagOn();
        app(ClientAnswerService::class)->script($this->brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::client($vera->id, $vera), null, (string) Str::uuid());
        $this->flagOn();

        $today = CarbonImmutable::today();
        $this->strategy($wave, 'PATCH', 'handoff', [
            'ack_by_on' => $today->addDays(3)->toDateString(), 'film_by_on' => $today->addDays(12)->toDateString(), 'upload_by_on' => $today->addDays(16)->toDateString(),
            'creator_notes' => 'Film in daylight, by a window if you can. Keep the cup in your hand while you speak, with the label towards the camera.',
        ]);
        app(HandoffSendService::class)->send($this->brand, $wave, $this->agency, $this->admin, $slot->ulid, ['acknowledge_warnings' => true]);
        $this->flagOn();
    }

    // ---- Stage 07 to 08: Mira films; her footage is approved; the job goes to Edna -------------------------------------------

    private function stepJob(): void
    {
        $who = $this->mira();
        $this->p73->request($who['user'], 'POST', "/api/v1/creators/me/assignments/{$who['assignment']}/brief/acknowledge");
        $this->fillFootage($who);
        app(FootageSubmitService::class)->submit($who['creator'], $who['user'], $who['assignment'], true);
        $this->flagOn();
        $this->p73->approveClips($this->theWave(), $this->admin, $who);
        $job = $this->p73->job($who);
        $this->p73->request($this->admin, 'POST', "{$this->base}/jobs/{$job->ulid}/assign", ['editor' => (string) $this->edna->ulid, 'revision' => (int) $job->refresh()->revision]);
        $this->p73->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/messages", ['body' => 'Should the price be on screen in the last line, or only spoken?', 'request_id' => (string) Str::uuid()]);
        $this->p73->request($this->admin, 'POST', "{$this->base}/jobs/{$job->ulid}/messages", ['body' => 'On screen as well, for the last two seconds.', 'request_id' => (string) Str::uuid()]);
    }

    // ---- Stage 08 to 09: Edna edits, the agency approves, the ads go to Vera, who starts her review -----------------------------

    private function stepBatch(): void
    {
        $who = $this->mira();
        $job = $this->p73->job($who);
        // Ada gave Edna the job at the step "job", so it is hers already: "Start" (claim) is only for a job taken from the open pool.
        foreach ($this->p73->adIds($this->edna, $this->base, $job) as $adId) {
            $this->p73->upload($this->edna, $this->base, $adId, Pl73WalkSeeder::V1, 18_000);
        }
        $this->p73->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/submit");
        foreach ($this->p73->current($this->edna, $this->base, $job) as $ad) {
            $this->p73->decide($this->admin, $this->base, $ad, 'approve');
        }
        $batch = $this->send($this->theWave(), (string) $job->ulid, self::BATCH, true, 'Here are Mira\'s first three ads for Slovakia. Tell us what you think of the hooks.');

        // Vera's review has begun and is not sent yet: changes on hook A with a note and a comment with a drawing, hook B approved.
        $vera = $this->vera();
        $items = $this->items($batch);
        $this->decide($vera, $items[0], 'changes_requested', 'Make the opening faster and show the cup sooner.');
        $this->clientComment($vera, $items[0], 2_000, 'The label is hard to read here.', $this->p73->rect('red', [0.55, 0.05], [0.95, 0.22]));
        $this->decide($vera, $items[1], 'approved', null);
    }

    // ---- Helpers ---------------------------------------------------------------------------------------------------------

    /** Copied from Pl73WalkSeeder::emptyWave(), with the campaign made "for a wave" and the guide's names. */
    private function wave(): Wave
    {
        $campaign = Campaign::factory()->forWave()->active()->create([
            'agency_id' => $this->agency->id, 'brand_id' => $this->brand->id, 'created_by_user_id' => $this->admin->id, 'name' => self::WAVE.' campaign',
        ]);
        $wave = Wave::factory()->forBrand($this->agency->id, $this->brand->id)->linkedTo($campaign->id)
            ->withMarkets([['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']]])
            ->create(['name' => self::WAVE, 'go_live_on' => CarbonImmutable::today()->addDays(70)->toDateString(), 'created_by_user_id' => $this->admin->id]);
        $this->flagOn();
        $spec = $this->p73->request($this->admin, 'GET', "{$this->base}/waves/{$wave->ulid}/settings");
        $this->p73->request($this->admin, 'PUT', "{$this->base}/waves/{$wave->ulid}/settings", [
            'aspect_ratios' => ['9:16'], 'min_seconds' => 15, 'max_seconds' => 30, 'subtitles' => null, 'placement' => null, 'end_card' => null,
            'edits_due_days_before_go_live' => 7, 'revision' => (int) ($spec['data']['revision'] ?? 0),
        ]);
        $this->p73->request($this->admin, 'PUT', $this->url($wave).'/strategy/markets/'.$this->market($wave).'/script-languages', ['languages' => ['sk']]);

        return $wave;
    }

    /** Copied from Pl32WalkSeeder::creator(), with the guide's e-mail domain. No avatar: the apps show initials. */
    private function creator(string $local, string $name): Creator
    {
        $user = User::factory()->creator()->create(['email' => $local.self::DOMAIN, 'name' => $name, 'password' => Hash::make(Str::random(40))]);
        $creator = Creator::factory()->approved()->kycVerified()->withContact()->create([
            'user_id' => $user->id, 'display_name' => $name, 'country_code' => 'SK', 'primary_language' => 'sk',
            'categories' => ['lifestyle'], 'is_discoverable' => true, 'avatar_path' => null,
        ]);
        AgencyCreatorRelation::factory()->create([
            'agency_id' => $this->agency->id, 'creator_id' => $creator->id, 'relationship_status' => RelationshipStatus::Roster,
            'is_blacklisted' => false, 'invited_by_user_id' => $this->admin->id, 'owner_user_id' => $this->admin->id,
        ]);

        return $creator;
    }

    /**
     * Mira's script in English and in Slovak, as the strategist types it: three hooks (spoken and on the screen) and four lines, the
     * last one the call to action. As Pl92WalkSeeder::texts(), with the origin "manual" (no AI mark in the pictures).
     */
    private function texts(Wave $wave, WaveScript $script): void
    {
        foreach (['en' => self::ENGLISH, 'sk' => self::SLOVAK] as $language => $texts) {
            $hooks = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get();
            foreach ($texts['hooks'] as $i => [$audio, $overlay]) {
                $hook = $hooks[$i] ?? throw new RuntimeException('GuideWalkSeeder: the script has fewer hooks than texts.');
                app(ScriptHookService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => [$language => $audio]] + ($overlay === null ? [] : ['overlay' => [$language => $overlay]])], (int) $hook->revision);
            }
            $query = static fn () => WaveScriptLine::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get();
            for ($n = $query()->count(); $n < count($texts['lines']); $n++) {
                app(ScriptLineService::class)->add($this->brand, $wave, $this->admin, $script->ulid);
            }
            $all = $query();
            foreach ($texts['lines'] as $i => $text) {
                $line = $all[$i] ?? throw new RuntimeException('GuideWalkSeeder: the script has fewer lines than texts.');
                $changes = ['texts' => [$language => $text]] + ($language === 'en' && $i === count($texts['lines']) - 1 ? ['cta' => true] : []);
                app(ScriptLineService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $line->ulid, $changes, (int) $line->revision);
            }
        }
    }

    /**
     * Copied from Pl73WalkSeeder::fillFootage(): the creator's empty required footage slots, each given a small walk clip by the
     * creator app's own calls.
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
                    throw new RuntimeException('GuideWalkSeeder: the store refused a clip part ('.$r->status().').');
                }
            }
            $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
            $this->flagOn();
        }
    }

    /** Copied from Pl8WalkSeeder::send(): the agency sends one approved job to the brand as a named batch. */
    private function send(Wave $wave, string $job, string $name, bool $downloads, ?string $note): string
    {
        $r = $this->request($this->admin, 'POST', "{$this->base}/waves/{$wave->ulid}/client-batches", [
            'name' => $name, 'jobs' => [$job], 'downloads_enabled' => $downloads, 'note' => $note,
        ]);
        $this->flagOn();

        return (string) $r['data']['id'];
    }

    /**
     * Copied from Pl8WalkSeeder::items().
     *
     * @return list<string> the ulids of the batch's live items of the current sending, in order
     */
    private function items(string $batch): array
    {
        $b = ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $batch)->firstOrFail();
        $out = [];
        foreach (ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $b->id)->whereNull('superseded_at')
            ->where('send_number', $b->send_count)->orderBy('id')->get() as $i) {
            $out[] = (string) $i->ulid;
        }

        return $out;
    }

    /** Copied from Pl8WalkSeeder::decide(): the portal's decision call, as the person, after the same wall. */
    private function decide(ClientPerson $p, string $item, string $decision, ?string $note): void
    {
        $found = $this->wall($p, $item);
        app(ClientAdDrafts::class)->decide($p, $found, $decision, $note, 0);
        $this->flagOn();
    }

    /**
     * Copied from Pl8WalkSeeder::clientComment().
     *
     * @param  array<string, mixed>|null  $drawing
     */
    private function clientComment(ClientPerson $p, string $item, int $atMs, string $body, ?array $drawing): string
    {
        $found = $this->wall($p, $item);
        $r = app(ClientAdConversation::class)->post($p, $found, $atMs, $body, $drawing, (string) Str::uuid());
        $this->flagOn();

        return (string) $r['id'];
    }

    /** Copied from Pl8WalkSeeder::wall(). */
    private function wall(ClientPerson $p, string $item): ClientAdBatchItem
    {
        $this->asPortal();
        $found = ClientAdWall::item($p, $item) ?? throw new RuntimeException('GuideWalkSeeder: the portal cannot see item '.$item.'.');

        return $found['item'];
    }

    /**
     * Copied from Pl8WalkSeeder::request(): one real request through the application kernel, as the given agency user, with client ad
     * review on (the shared Pl73WalkSeeder::request() switches on only the flags of the walks below it).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(User $user, string $method, string $uri, array $payload): array
    {
        $this->breathe();
        $this->flagOn();
        app(TenancyContext::class)->forget();
        Auth::guard('web')->setUser($user);
        $body = $payload === [] ? null : (string) json_encode($payload);
        $request = Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $body);
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("GuideWalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagOn();
        $out = json_decode((string) $response->getContent(), true);

        return is_array($out) ? $out : [];
    }

    /** Copied from Pl8WalkSeeder::asPortal(): a portal request starts with no agency session and no tenant. */
    private function asPortal(): void
    {
        $this->flagOn();
        app('auth')->forgetGuards();
        app(TenancyContext::class)->forget();
    }

    /**
     * What a portal request does before its controller calls a service: no agency session, and the brand's agency as the tenant.
     *
     * @template T
     *
     * @param  \Closure(): T  $do
     * @return T
     */
    private function asClient(\Closure $do): mixed
    {
        $this->asPortal();

        return app(TenancyContext::class)->runAs($this->agency->id, $do);
    }

    private function brandUrl(): string
    {
        return "/api/v1/agencies/{$this->agency->ulid}/brands/{$this->brand->ulid}";
    }

    /** One of the agency's own brand files, as Ada's "Upload files" sends it: init, the PUT to the store, complete. */
    private function agencyFile(string $name, string $type): void
    {
        $bytes = WalkBytes::pdf();
        $init = $this->request($this->admin, 'POST', $this->brandUrl().'/files/uploads/init', ['mime_type' => 'application/pdf', 'declared_bytes' => strlen($bytes), 'file_type' => $type]);
        $url = (string) $init['data']['upload_url'];
        if (str_starts_with($url, '/_test/')) {
            // A store without signed links (the tests' fake disk): the object goes where the link would have put it.
            Storage::disk('media')->put((string) $init['data']['upload_id'], $bytes);
        } elseif (! Http::withBody($bytes, 'application/pdf')->put($url)->successful()) {
            throw new RuntimeException('GuideWalkSeeder: the store refused the agency file.');
        }
        $this->request($this->admin, 'POST', $this->brandUrl().'/files/uploads/complete', ['upload_id' => $init['data']['upload_id'], 'original_filename' => $name, 'file_type' => $type]);
    }

    /** Copied from OnboardingScenes::filesUpload() (private there): one PDF from the portal's Files page, optionally for a request. */
    private function clientUpload(ClientPerson $person, string $name, ?string $requestUlid, ?string $note): void
    {
        $bytes = WalkBytes::pdf();
        $files = app(ClientFiles::class);
        $start = $files->start($person, $name, strlen($bytes), 'application/pdf', $requestUlid);
        foreach ($files->signParts($person, $start['upload'], range(1, (int) $start['part_count']))['parts'] as $part) {
            (new OnboardingScenes)->putPart($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
        }
        $files->complete($person, $start['upload'], $note);
    }

    /**
     * Copied from Pl8WalkSeeder::breathe(): the seed makes more writes in a minute than a person would, and the product's rate limits
     * (counted in the cache) would refuse it. The cache of this throwaway database is emptied between steps: not product data.
     */
    private function breathe(): void
    {
        Cache::flush();
    }

    /** @return array{user: User, creator: Creator, slot: WaveCreator, assignment: string} */
    private function mira(): array
    {
        $wave = $this->theWave();
        $user = User::query()->where('email', self::MIRA)->firstOrFail();
        $creator = Creator::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $wave->campaign_id)->where('creator_id', $creator->id)->firstOrFail();

        return ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
    }

    private function vera(): ClientPerson
    {
        return $this->person(self::VERA);
    }

    private function person(string $email): ClientPerson
    {
        return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $this->brand->id)->where('email_normalized', $email)->whereNull('removed_at')->firstOrFail();
    }

    private function theWave(): Wave
    {
        return Wave::query()->withoutGlobalScopes()->where('brand_id', $this->brand->id)->where('name', self::WAVE)->firstOrFail();
    }

    private static function slotOf(Wave $wave): ?WaveCreator
    {
        return WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->first();
    }

    private function market(Wave $wave, string $code = 'SK'): string
    {
        return (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $code)->value('ulid');
    }

    /**
     * A concept's reference picture, by the card's "Image" button's three calls: init, the PUT to the store, complete (the store makes
     * the thumbnail in the queue). The test fallback ('/_test/') is the same as agencyFile()'s.
     */
    private function conceptPicture(Wave $wave, string $concept, string $name): void
    {
        $bytes = self::pictureBytes(800, 500);
        $init = $this->strategy($wave, 'POST', "concepts/{$concept}/images/uploads/init", ['mime_type' => 'image/png', 'declared_bytes' => strlen($bytes), 'original_filename' => $name]);
        $url = (string) $init['data']['upload_url'];
        if (str_starts_with($url, '/_test/')) {
            Storage::disk('media')->put((string) $init['data']['upload_id'], $bytes);
        } elseif (! Http::withBody($bytes, 'image/png')->put($url)->successful()) {
            throw new RuntimeException('GuideWalkSeeder: the store refused the concept picture.');
        }
        $this->strategy($wave, 'POST', "concepts/{$concept}/images/uploads/complete", ['upload_id' => $init['data']['upload_id']]);
    }

    /**
     * The queue worker makes a concept picture's thumbnail after its upload (GenerateConceptImageThumbnail). A concept ticked before
     * that freezes a copy without it, and the approved concept then reads "Changed since approval" once the thumbnail is made; so the
     * ticks wait for it, as a person would see the picture on the card first. The sync queue of the tests has made it already.
     */
    private function thumbnailsMade(Wave $wave): void
    {
        $concepts = WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->pluck('id');
        for ($i = 0; $i < 120; $i++) {
            if (! WaveConceptImage::query()->withoutGlobalScopes()->whereIn('concept_id', $concepts)->where('status', WaveConceptImage::READY)->whereNull('thumb_key')->exists()) {
                return;
            }
            usleep(500_000);
        }
        throw new RuntimeException('GuideWalkSeeder: a concept picture has no thumbnail after a minute (is the queue worker running?).');
    }

    /** Copied from Pl23WalkSeeder::imageBytes() (private there), PNG only: a warm field with a white round, a cup seen from above. */
    private static function pictureBytes(int $w, int $h): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('GuideWalkSeeder: the concept picture needs PHP\'s GD extension.');
        }
        $im = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagefilledrectangle($im, 0, 0, $w, $h, (int) imagecolorallocate($im, 245, 165, 36));
        imagefilledellipse($im, (int) ($w / 2), (int) ($h / 2), (int) ($h * 0.8), (int) ($h * 0.8), (int) imagecolorallocate($im, 255, 255, 255));
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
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

    /** Every PL flag, in this throwaway database only. */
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
