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
use App\Modules\Ai\Services\AiLimits;
use App\Modules\Ai\Services\AiMoney;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Stage 10 of the picture guide, "Seeing the whole wave, and AI drafts": the seeder's last step
 * - "ai": the AI drafts of "Oatvane Spring", by the pretend provider only (AI_PROVIDER=fake: it writes plain sample texts, sends nothing
 *   and costs nothing real). Pat, the platform admin, sets the three AI limits first (10-12): without them no draft can be asked for.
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
        $this->s10Ask($wave, 'usps', []);
        $usps = $this->s10Waiting($wave, 'usps');
        $this->request($this->admin, 'POST', $this->url($wave).'/ai/drafts/accept', ['drafts' => [$usps[0]['id']]]);

        // 2. The matrix of Slovakia: only empty cells get a draft, and the new USP's three cells are the empty ones.
        $this->s10Ask($wave, "matrix/{$sk}", []);
        // 3. The concepts of Slovakia.
        $this->s10Ask($wave, "concepts/{$sk}", []);

        // 4. A new script for Mira (the "AI draft" under her name in the list of scripts), from her persona's concept, 30 seconds. Ada
        //    opens the draft, empties hook C (the draft card's Edit, then Save) and accepts the rest: Mira's script 2.
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: no creator in the wave.');
        $concept = (string) (WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('title', self::CONCEPTS[0][2])->value('ulid')
            ?? throw new RuntimeException('GuideWalkSeeder: the concept "'.self::CONCEPTS[0][2].'" is missing.'));
        $newScript = "creators/{$slot->ulid}/script";
        $this->s10Ask($wave, $newScript, ['concept' => $concept, 'duration_seconds' => 30, 'product' => self::S10_PRODUCT]);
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
        $this->s10Ask($wave, "scripts/{$script}", ['concept' => $concept, 'product' => self::S10_PRODUCT]);
        // 6. Its Slovak texts (the line "Empty texts in Slovak"); Mira is a woman, which the box asks every time.
        $this->s10Ask($wave, "scripts/{$script}/languages/sk", ['speaker' => 'woman', 'product' => self::S10_PRODUCT]);

        // Last (reachedAi() looks for it): a second new script for Mira, a shorter one, waits under her name.
        $this->s10Ask($wave, $newScript, ['concept' => $concept, 'duration_seconds' => 15, 'product' => self::S10_PRODUCT]);
        $this->flagOn();
    }

    /**
     * One question to the AI, as the page's box "Write drafts" sends it, then the AI's own job, worked as its worker would (the queue
     * `ai` of the connection `database_ai`). Red unless the run ends with drafts.
     *
     * @param  array<string, mixed>  $body
     */
    private function s10Ask(Wave $wave, string $place, array $body): void
    {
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
