<?php

declare(strict_types=1);

namespace Database\Seeders\Guide;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Enums\AiLimitScope;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Jobs\WriteAiDrafts;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Ai\Providers\Fake\FakeAiProvider;
use App\Modules\Ai\Services\AiLimits;
use App\Modules\Ai\Services\AiMoney;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Stage 10 of the picture guide, "Seeing the whole wave, and AI drafts": the seeder's last step
 * - "ai": the AI drafts of "Oatvane Spring", by the pretend provider only (AI_PROVIDER=fake: it sends nothing and costs nothing real;
 *   the step refuses any other provider). Its own texts are fillers ("Sample reason 1"); ruling 2a of batch D wants believable drafts in
 *   the pictures, so before each question the step puts in the pretend provider's line the answer it is to give (FakeAiProvider::then(),
 *   which exists for that), written here for Oatvane in the style of the example, and checked against what the product asked. Pat, the platform admin, sets the three AI limits first (10-12): without them no draft can be asked for.
 *   Then Ada asks for drafts in the six places of the strategy, by the pages' own calls:
 *   1. the USPs: three drafts; she accepts the first, which becomes a fourth USP; two wait (10-05);
 *   2. the messaging matrix of Slovakia: the new USP's column is empty, so the AI drafts its three cells; they wait (10-06);
 *   3. the concepts of Slovakia: three drafts wait (10-07);
 *   4. a new script for Mira from the concept "The kettle race": she empties hook C in the draft and accepts the rest, so Mira's script 2
 *      is a Draft whose hooks A and B and four lines read "From an AI draft" (10-11), and whose hook C is empty;
 *   5. the empty part of that script (hook C): one draft waits (10-09);
 *   6. the Slovak texts of that script (Mira speaks): one draft waits (10-10);
 *   and last a second new script for Mira, a shorter one: its draft waits under her name (10-08).
 * The Progress view (10-01, 10-02) is photographed at the step "signed" (stage 09), before any of this.
 *
 * The AI's job runs on its own queue (`database_ai`, queue `ai`, WriteAiDrafts), which the guide's one worker (make.sh) does not read:
 * the step works that queue itself after each question, with the product's own worker command, as the AI's worker would. So a draft
 * asked in a picture of the run (10-04) waits: the box shows "Waiting for the AI service", as it does while a real service writes.
 *
 * In a file of its own so that the helper of stage 10 edits only this file (Pedram's ruling of 2026-12-16). Used by
 * Database\Seeders\GuideWalkSeeder, whose properties and private helpers it uses. A private helper added here starts with `s10`.
 */
trait GuideStage10
{
    /** The product a script is about, as Ada types it in the box (the questionnaire names three products, so the AI is not told one). */
    public const string S10_PRODUCT = 'Oatvane Cup, apple and cinnamon';

    /**
     * What Pat sets on the admin app's page "AI limits" (10-12), in the order he sets them: the scope, the amount in US cents and his
     * reason. The amounts are the page's own examples (the greyed text in an empty field). Invented.
     */
    private const array S10_LIMITS = [
        ['platform', 25_000, 'The monthly amount agreed for AI drafts on the whole platform.'],
        ['agency_default', 5_000, 'Every agency starts with fifty dollars a month for AI drafts.'],
        ['run', 50, 'One draft may cost at most fifty cents, so a mistake stays small.'],
    ];

    /**
     * What the pretend AI answers in the step (ruling 2a of batch D), invented here for Oatvane in the example's style. Written from the
     * questionnaire's answers (Pl91WalkSeeder, GuideWalkSeeder::ANSWERS) as a model would: the cup's paper, the half-price first box with a
     * subscription that pauses, the price of a cup. No word "sample", which the step's last check looks for. The persona and USP by their
     * titles: the product gives the AI marks (P1, U2) and the answer is put in those marks by the titles it was given.
     */
    private const array S10_USPS = [
        ['The cup goes in the paper bin', 'Cup and lid are paper, with no plastic lining, so the whole cup goes in the paper bin after breakfast.', 'The empty cup dropped in the paper bin on the way out', 'Breakfast done. Cup in the paper bin.'],
        ['Half price to start, pause any time', 'The first box is half price with a monthly subscription, and the subscription can be paused whenever a week needs it.', 'A holiday week, and the box simply waits', 'Away for a week? Your box waits.'],
        ['A whole breakfast for 1.90 euro', 'One cup costs 1.90 euro, and the box of 12 costs 19.90 euro.', 'The price of the cup beside the price of a bakery coffee', 'Breakfast, warm, for 1.90.'],
    ];

    /** The matrix cells the AI drafts for the new USP (the first above, accepted), by persona title: level, message line, why. */
    private const array S10_CELLS = [
        'The parent out of the door' => ['low', null, 'On a school morning the bin is the last thing anybody thinks about.'],
        'The early shift worker' => ['support', 'The corridor has a paper bin. That is all the washing-up there is.', 'There is no sink by the machine, only a bin.'],
        'The desk starter' => ['support', 'Nothing left on the desk but the smell of cinnamon.', 'Reads labels, and notices what is left over.'],
    ];

    /** persona title, USP titles, title, stage, product, angle, message, hypothesis, hook, pictures, points, payoff, call */
    private const array S10_CONCEPTS = [
        ['The parent out of the door', ['Warm in ninety seconds', 'Full until lunch'], 'Two schoolbags and one cup', 'mofu', 'Oatvane Cup, apple and cinnamon',
            'The minutes between packing the bags and the school gate, counted on the cup.', 'A warm breakfast fits between two school runs.',
            'Parents trust a morning they recognise more than a promise about taste.', 'Two schoolbags packed, and my breakfast is still warm.',
            'Handheld in the hallway: the cup on the shoe cabinet, a timer in the corner of the screen.',
            ['The kettle goes on before the coats', 'Ninety seconds while the bags are zipped', 'Eaten on the walk to the gate'],
            'The school bell rings and the cup is empty.', 'Try the first box at half price.'],
        ['The early shift worker', ['Full until lunch', 'The cup goes in the paper bin'], 'One shelf in the locker', 'bofu', 'Oatvane Box of 12',
            'A box kept in the work locker, one cup for the start of every shift.', 'A box in the locker is a breakfast before every shift.',
            'Shift workers buy for the week, not for the morning.', 'My locker has one shelf, and this is what is on it.',
            'The changing room before five, in low light; the box opened on the bench.',
            ['The box on the locker shelf', 'Hot water from the tap in the corridor', 'The cup in the paper bin, and back to work'],
            'Twelve shifts, twelve breakfasts, nothing to carry home.', 'Order the box of 12 for your locker.'],
        ['The desk starter', ['Full until lunch', 'Nothing to hide in it'], 'The biscuit drawer stays shut', 'mofu', 'Oatvane Cup, plain with sea salt',
            'The hunger at ten o\'clock at the desk, and the drawer nobody opens any more.', 'A breakfast at the desk that lasts past ten.',
            'People who skip breakfast know the exact hour they get hungry.', 'Nobody has opened the biscuit drawer all week.',
            'Over the shoulder at a desk: the office kettle, the cup beside the keyboard, the clock at 10:00.',
            ['The office kettle at half past eight', 'Seven ingredients, read while it softens', 'Ten o\'clock, and no snack'],
            'The meeting runs late and nobody reaches for the drawer.', 'Keep a box of 12 in your desk drawer.'],
    ];

    /**
     * The scripts the AI drafts, from the concept "The kettle race": hooks (said, on the screen, pictures, shot) and lines (said, pictures,
     * shot, whether it asks the viewer to act). "script30" is Mira's script 2 (Ada empties its hook C before accepting it); "fill" is the
     * new hook C the AI drafts for it; "script15" is the shorter one that waits under her name.
     */
    private const array S10_SCRIPTS = [
        'script30' => [
            'hooks' => [
                ['The kettle is on. Let\'s see who wins.', 'Kettle vs. shoes', 'Close-up of the kettle being switched on; two small pairs of shoes by the door behind it.', 'close_up'],
                ['I have breakfast in the time it takes to find one glove.', 'One glove. One breakfast.', 'She holds a single child\'s glove up to the camera.', 'medium'],
                ['Every morning it is me against the kettle.', 'Round one', 'A wide shot of a busy hallway, coats half on.', 'wide'],
            ],
            'lines' => [
                ['Hot water in the cup, lid on, and then the shoes.', 'Pouring from the kettle into the cup on the counter.', 'detail', false],
                ['By the time both pairs are on, the 90 seconds are up.', 'Tying a small shoe while the cup waits on the cabinet.', 'medium', false],
                ['Warm apple and cinnamon, and I am full until lunch.', 'She eats a spoonful by the open door.', 'creator_to_camera', false],
                ['Your first box is half price. Try it.', 'The cup held up to the camera, the door open behind her.', 'creator_to_camera', true],
            ],
        ],
        'fill' => [
            'hooks' => [
                ['Some mornings the kettle wins. Not today.', 'Not today, kettle', 'She taps the kettle as it clicks off, the cup already in her hand.', 'close_up'],
            ],
            'lines' => [],
        ],
        'script15' => [
            'hooks' => [
                ['Kettle on, shoes on, breakfast done.', 'Done in 90 seconds', 'Three quick cuts: the kettle, the shoes, the cup.', 'detail'],
                ['The kettle and I have a race every morning.', 'Me vs. the kettle', 'She points at the kettle, then at the camera.', 'creator_to_camera'],
                ['This is breakfast when there is no time for breakfast.', 'No time? Fine.', 'In her coat at the door, the cup in her hand.', 'medium'],
            ],
            'lines' => [
                ['Hot water, 90 seconds, stir.', 'Pouring and stirring, seen from above.', 'top_down', false],
                ['Apple and cinnamon, and it lasts until lunch.', 'A spoonful at the door.', 'creator_to_camera', false],
                ['Your first box is half price.', 'The cup held up to the camera.', 'creator_to_camera', true],
            ],
        ],
    ];

    /** The Slovak the AI drafts for script 2's English (Mira speaks, so a woman's forms), English => Slovak. Every number is kept. */
    private const array S10_SLOVAK = [
        'The kettle is on. Let\'s see who wins.' => 'Kanvica je zapnutá. Uvidíme, kto vyhrá.',
        'Kettle vs. shoes' => 'Kanvica vs. topánky',
        'I have breakfast in the time it takes to find one glove.' => 'Raňajkujem za ten čas, kým nájdem jednu rukavicu.',
        'One glove. One breakfast.' => 'Jedna rukavica. Jedny raňajky.',
        'Hot water in the cup, lid on, and then the shoes.' => 'Horúca voda do pohára, viečko navrch a potom topánky.',
        'By the time both pairs are on, the 90 seconds are up.' => 'Kým sú obuté oba páry, 90 sekúnd je preč.',
        'Warm apple and cinnamon, and I am full until lunch.' => 'Teplé jablko so škoricou a som sýta až do obeda.',
        'Your first box is half price. Try it.' => 'Prvá škatuľa je za polovicu. Vyskúšaj ju.',
    ];

    private function stepAi(): void
    {
        $wave = $this->theWave();
        $sk = $this->market($wave);

        // Pat, in the admin app's "AI limits": the platform's amount per month, the default per agency and the most one draft may cost,
        // each with a reason. By the service the page's "Set" calls (AdminAiLimitController::set); a platform admin's request has no
        // agency.
        $pat = User::query()->where('email', self::PAT)->firstOrFail();
        app(TenancyContext::class)->forget();
        foreach (self::S10_LIMITS as [$scope, $cents, $reason]) {
            app(AiLimits::class)->set(AiLimitScope::from($scope), null, AiMoney::fromCents($cents), $pat, $reason);
        }
        $this->flagOn();

        // 1. The USPs (the button "AI draft" above the cards, no PDF): three drafts. Ada accepts the first; the two others wait.
        $this->s10Ask($wave, 'usps', [], 'usps');
        $usps = $this->s10Waiting($wave, 'usps');
        $this->request($this->admin, 'POST', $this->url($wave).'/ai/drafts/accept', ['drafts' => [$usps[0]['id']]]);

        // 2. The matrix of Slovakia: only empty cells get a draft, and the new USP's three cells are the empty ones.
        $this->s10Ask($wave, "matrix/{$sk}", [], 'matrix');
        // 3. The concepts of Slovakia.
        $this->s10Ask($wave, "concepts/{$sk}", [], 'concepts');

        // 4. A new script for Mira (the "AI draft" under her name in the list of scripts), from her persona's concept, 30 seconds. Ada
        //    opens the draft, empties hook C (the draft card's Edit, then Save) and accepts the rest: Mira's script 2.
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: no creator in the wave.');
        $concept = (string) (WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('title', self::CONCEPTS[0][2])->value('ulid')
            ?? throw new RuntimeException('GuideWalkSeeder: the concept "'.self::CONCEPTS[0][2].'" is missing.'));
        $newScript = "creators/{$slot->ulid}/script";
        $this->s10Ask($wave, $newScript, ['concept' => $concept, 'duration_seconds' => 30, 'product' => self::S10_PRODUCT], 'script30');
        $draft = $this->s10Waiting($wave, $newScript)[0];
        $hookC = [];
        foreach ($draft['content'] as $field => $value) {
            if (preg_match('/^hook_3_(audio|overlay|visual)$/', $field) === 1 && $value !== null) {
                $hookC[$field] = null;
            }
        }
        if ($hookC === []) {
            throw new RuntimeException('GuideWalkSeeder: the AI draft of a new script has no hook C.');
        }
        $this->request($this->admin, 'PATCH', $this->url($wave)."/ai/drafts/{$draft['id']}", $hookC);
        $this->request($this->admin, 'POST', $this->url($wave).'/ai/drafts/accept', ['drafts' => [$draft['id']]]);
        $script = self::s10Script($slot) ?? throw new RuntimeException('GuideWalkSeeder: the accepted draft made no second script for Mira.');

        // 5. The empty part of script 2 (the line "Empty hooks and lines" above its brief): hook C.
        $this->s10Ask($wave, "scripts/{$script}", ['concept' => $concept, 'product' => self::S10_PRODUCT], 'fill');
        // 6. Its Slovak texts (the line "Empty texts in Slovak"); Mira is a woman, which the box asks every time.
        $this->s10Ask($wave, "scripts/{$script}/languages/sk", ['speaker' => 'woman', 'product' => self::S10_PRODUCT], 'slovak');

        // Last (reachedAi() looks for it): a second new script for Mira, a shorter one, waits under her name.
        $this->s10Ask($wave, $newScript, ['concept' => $concept, 'duration_seconds' => 15, 'product' => self::S10_PRODUCT], 'script15');
        $this->flagOn();

        // Ruling 2a of batch D: no filler of the pretend AI is left in a draft or a USP of the wave (its own texts all say "Sample", or put
        // "Slovak:" before the English). Red otherwise: an answer of the step's own was not the one used.
        $texts = json_encode([
            AiDraft::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->pluck('content')->all(),
            WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->pluck('title')->all(),
        ], JSON_UNESCAPED_UNICODE);
        if (preg_match('/\bsample\b|pretend AI|Slovak: /i', (string) $texts) === 1) {
            throw new RuntimeException('GuideWalkSeeder: a draft of the step "ai" holds the pretend AI\'s own filler, not the step\'s answer.');
        }
    }

    /**
     * One question to the AI, as the page's box "Write drafts" sends it, then the AI's own job, worked as its worker would (the queue
     * `ai` of the connection `database_ai`). Red unless the run ends with drafts.
     *
     * @param  array<string, mixed>  $body
     * @param  'usps'|'matrix'|'concepts'|'script30'|'fill'|'script15'|'slovak'  $answer  what the pretend AI is to answer (above)
     */
    private function s10Ask(Wave $wave, string $place, array $body, string $answer): void
    {
        $fake = app(AiProvider::class);
        if (! $fake instanceof FakeAiProvider) {
            throw new RuntimeException('GuideWalkSeeder: the guide asks the pretend AI only (AI_PROVIDER=fake).');
        }
        $fake->then(static fn (AiRequest $request): string => self::s10Answer($answer, $request));
        $asked = $this->request($this->admin, 'POST', $this->url($wave)."/ai/{$place}", $body);
        $id = (string) ($asked['data']['run']['id'] ?? throw new RuntimeException("GuideWalkSeeder: asking the AI for {$place} gave no run."));
        $this->flagOn();
        Artisan::call('queue:work', ['connection' => WriteAiDrafts::CONNECTION, '--queue' => WriteAiDrafts::QUEUE, '--stop-when-empty' => true, '--tries' => 1, '--sleep' => 0]);
        $run = AiRun::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
        if ($run->state !== AiRunState::Done) {
            throw new RuntimeException("GuideWalkSeeder: the AI run for {$place} ended {$run->state->value} ({$run->failure_code}).");
        }
        $this->flagOn();
    }

    /**
     * The pretend AI's answer to one question of the step, in the shape the product asked for, from the texts above. Red when the
     * question is not the one the step expects (another count of hooks, lines, cells or concepts; a text to translate it has no Slovak for).
     */
    private static function s10Answer(string $answer, AiRequest $request): string
    {
        preg_match('/<data>(.*)<\/data>/s', $request->data, $m);
        $data = (array) json_decode($m[1] ?? '', true);
        $asked = static fn (string $pattern): int => preg_match($pattern, $request->instructions, $c) === 1 ? (int) $c[1] : 0;
        $wrong = static fn (string $what): RuntimeException => new RuntimeException("GuideWalkSeeder: the AI was asked something else than the step expects ({$answer}: {$what}).");
        $marks = static function (string $list, string $key) use ($data): array {
            $out = [];
            foreach ((array) ($data[$list] ?? []) as $row) {
                $out[(string) ($row['title'] ?? '')] = (string) ($row[$key] ?? '');
            }

            return $out;
        };

        $out = match ($answer) {
            'usps' => ['usps' => array_map(
                static fn (array $u): array => ['title' => $u[0], 'explainer' => $u[1], 'creative_angle' => $u[2], 'copy_seed' => $u[3]],
                $asked('/exactly (\d+)/') === count(self::S10_USPS) ? self::S10_USPS : throw $wrong('the number of USPs'),
            )],
            'matrix' => ['cells' => array_map(static function (array $cell) use ($marks, $wrong): array {
                $persona = array_search($cell['persona'] ?? '', $marks('personas', 'persona'), true);
                $usp = array_search($cell['usp'] ?? '', $marks('usps', 'usp'), true);
                if ($usp !== self::S10_USPS[0][0] || ! isset(self::S10_CELLS[$persona])) {
                    throw $wrong('a cell of another USP or persona');
                }
                [$level, $line, $why] = self::S10_CELLS[$persona];

                return ['persona' => $cell['persona'], 'usp' => $cell['usp'], 'level' => $level, 'message_line' => $line, 'rationale' => $why];
            }, count((array) ($data['cells_to_fill'] ?? [])) === count(self::S10_CELLS) ? array_values((array) $data['cells_to_fill']) : throw $wrong('the number of cells'))],
            'concepts' => ['concepts' => array_map(static function (array $c) use ($marks, $wrong): array {
                $usps = array_map(static fn (string $title): string => $marks('usps', 'usp')[$title] ?? throw $wrong('a USP'), $c[1]);

                return [
                    'persona' => $marks('personas', 'persona')[$c[0]] ?? throw $wrong('a persona'), 'usps' => $usps, 'title' => $c[2], 'funnel_stage' => $c[3],
                    'product' => $c[4], 'angle' => $c[5], 'primary_message' => $c[6], 'hypothesis' => $c[7], 'hook' => $c[8], 'format_visual' => $c[9],
                    'key_points' => $c[10], 'payoff' => $c[11], 'cta' => $c[12],
                ];
            }, $asked('/exactly (\d+)/') === count(self::S10_CONCEPTS) ? self::S10_CONCEPTS : throw $wrong('the number of concepts'))],
            'script30', 'fill', 'script15' => (static function () use ($answer, $asked, $wrong, $request): array {
                $script = self::S10_SCRIPTS[$answer];
                $lines = str_contains($request->instructions, '- lines: three to eight') ? 'all' : (str_contains($request->instructions, '- lines: an empty list') ? 'none' : 'gaps');
                if ($asked('/hooks: exactly (\d+)/') !== count($script['hooks']) || $lines !== ($script['lines'] === [] ? 'none' : 'all')) {
                    throw $wrong('the number of hooks or lines');
                }

                return [
                    'hooks' => array_map(static fn (array $h): array => ['audio' => $h[0], 'overlay' => $h[1], 'visual_description' => $h[2], 'shot_type' => $h[3]], $script['hooks']),
                    'lines' => array_map(static fn (array $l): array => ['text' => $l[0], 'visual_description' => $l[1], 'shot_type' => $l[2], 'cta' => $l[3]], $script['lines']),
                ];
            })(),
            'slovak' => ['texts' => array_values(array_map(
                static fn (array $t): array => ['n' => $t['n'], 'text' => self::S10_SLOVAK[$t['text']] ?? throw $wrong("text {$t['n']} ({$t['kind']}) has no Slovak")],
                array_filter((array) ($data['texts'] ?? []), static fn (array $t): bool => $t['translate'] === true),
            ))],
            default => throw $wrong('an unknown answer'),
        };

        return (string) json_encode($out, JSON_UNESCAPED_UNICODE);
    }

    /**
     * The drafts that wait in one place, as the page reads them.
     *
     * @return non-empty-list<array{id: string, content: array<string, mixed>}>
     */
    private function s10Waiting(Wave $wave, string $place): array
    {
        $page = $this->request($this->admin, 'GET', $this->url($wave)."/ai/{$place}", []);
        $out = [];
        foreach ((array) ($page['data']['drafts'] ?? []) as $d) {
            $out[] = ['id' => (string) $d['id'], 'content' => (array) $d['content']];
        }
        if ($out === []) {
            throw new RuntimeException("GuideWalkSeeder: no AI draft waits for {$place}.");
        }

        return $out;
    }

    /** Mira's second live script (the one made from the AI's draft), or null before the step "ai". */
    private static function s10Script(WaveCreator $slot): ?string
    {
        $ulid = WaveScript::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->skip(1)->value('ulid');

        return $ulid === null ? null : (string) $ulid;
    }

    /**
     * Whether the example has reached the step "ai": the step's last question, a second new script for Mira, has its draft waiting.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedAi(array $ids): bool
    {
        if ($ids['slot'] === null) {
            return false;
        }
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('ulid', $ids['slot'])->value('id');

        return AiDraft::query()->withoutGlobalScopes()->where('kind', AiKind::Scripts->value)->where('wave_creator_id', $slot)->whereNull('script_id')
            ->where('state', AiDraftState::Proposed->value)->exists();
    }

    /**
     * The ids stage 10's pictures need beyond GuideWalkSeeder::ids(), by name (null where the example has not got there): Mira's
     * script 2, made from the AI's draft (10-09, 10-10, 10-11).
     *
     * @return array<string, string|null>
     */
    private static function ids10(?Wave $wave, ?WaveCreator $slot): array
    {
        return ['s10_script' => $slot === null ? null : self::s10Script($slot)];
    }
}
