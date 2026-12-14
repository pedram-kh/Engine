<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Strategy\Enums\MatrixLevel;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveUsp;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/** PL-9.2 — the creators world with the AI flag on: one persona of Slovakia, two USPs, one concept, one creator's place. All text is invented. */
final class Pl92Fixtures
{
    /** @return array<string, mixed> */
    public static function world(): array
    {
        $w = ScriptFixtures::world();
        Feature::activate(AiEnabled::NAME);
        $w['brand']->update(['name' => 'Example Oats', 'description' => 'An invented breakfast.', 'industry' => 'food']);
        Pl91Fixtures::limits();
        Pl91Fixtures::answers($w, ['products' => [['name' => 'Oat Cup', 'url_link' => null]]]);
        $persona = ConceptFixtures::persona($w);
        $persona->update(['name' => 'Invented Ivana', 'title' => 'Busy mother']);
        $u1 = ConceptFixtures::usp($w, 'Ready in 90 seconds');
        $u2 = ConceptFixtures::usp($w, 'Nothing to wash up');
        ConceptFixtures::cell($persona, $u1, MatrixLevel::Priority)->update(['message_line' => 'Breakfast before the bus', 'rationale' => 'A secret reason']);
        $concept = ConceptFixtures::make($w, $persona, ['title' => 'One cup, one lift', 'angle' => 'A race with the lift', 'hook' => 'The doors close in 90 seconds', 'usps' => [$u1->ulid, $u2->ulid]]);
        [$slot] = ScriptFixtures::slot($w);
        ScriptFixtures::languages($w, 'SK', ['sk', 'hu'])->assertSuccessful();

        return $w + ['persona' => $persona, 'u1' => $u1, 'u2' => $u2, 'concept' => $concept, 'slot' => $slot, 'concepts' => 'concepts/'.$w['mk']['SK'], 'new' => "creators/{$slot->ulid}/script"];
    }

    /**
     * A Draft script on the creator's place: hook A with both texts, hook B only spoken, hook C empty, two lines.
     *
     * @param  array<string, mixed>  $w
     */
    public static function written(array $w): WaveScript
    {
        $script = ScriptFixtures::script($w['slot']);
        [$a, $b] = ScriptFixtures::hooksOf($script);
        ScriptFixtures::text($a, 'audio', 'I have 90 seconds before the lift comes.');
        ScriptFixtures::text($a, 'overlay', 'Breakfast in 90 seconds flat');
        ScriptFixtures::text($b, 'audio', 'This is my whole breakfast.');
        ScriptFixtures::line($script, 0, 'It has 14 g of protein and 2.5 g of sugar.');
        ScriptFixtures::line($script, 1, 'Pour, wait, eat. Try the Oat Cup.', cta: true);

        return $script;
    }

    /** A person deletes both USPs or one of them: the concept that uses them first, as the screen asks for. @param array<string, mixed> $w */
    public static function deleteUsps(array $w, string ...$keys): void
    {
        DB::table('wave_concept_usps')->delete();
        DB::table('wave_matrix_cells')->delete();
        foreach ($keys as $key) {
            StrategyFixtures::call($w['manager'], 'DELETE', StrategyFixtures::u($w, 'usps/'.$w[$key]->ulid))->assertSuccessful();
        }
    }

    /** @param list<array<string, mixed>> $concepts */
    public static function conceptAnswer(array $concepts): string
    {
        return (string) json_encode(['concepts' => array_map(static fn (array $c): array => $c + [
            'persona' => 'P1', 'usps' => ['U1'], 'title' => 'A title', 'funnel_stage' => 'tofu', 'product' => null, 'angle' => 'An angle.', 'primary_message' => 'A message.',
            'hypothesis' => 'A reason.', 'hook' => 'A hook.', 'format_visual' => 'A picture.', 'key_points' => ['One', 'Two'], 'payoff' => 'An end.', 'cta' => 'A call.',
        ], $concepts)]);
    }

    /**
     * @param  array<int, string>  $hooks  what is said in each
     * @param  array<int, string>  $lines
     */
    public static function scriptAnswer(array $hooks, array $lines): string
    {
        return (string) json_encode([
            'hooks' => array_map(static fn (string $h): array => ['audio' => $h, 'overlay' => 'On: '.$h, 'visual_description' => 'See: '.$h, 'shot_type' => 'creator_to_camera'], $hooks),
            'lines' => array_map(static fn (string $l, int $i): array => ['text' => $l, 'visual_description' => 'See: '.$l, 'shot_type' => 'creator_to_camera', 'cta' => $i === count($lines) - 1], $lines, array_keys($lines)),
        ]);
    }

    /** @param array<int, string> $texts in the order they were sent */
    public static function textsAnswer(array $texts): string
    {
        return (string) json_encode(['texts' => array_map(static fn (string $t, int $i): array => ['n' => $i + 1, 'text' => $t], $texts, array_keys($texts))], JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, mixed> $w the body of the question for a script */
    public static function from(array $w): array
    {
        return ['concept' => $w['concept']];
    }

    /** @return array<string, mixed> the data block of a request, read back */
    public static function sent(int $i = 0): array
    {
        return (array) json_decode(substr(Pl91Fixtures::fake()->requests[$i]->data, 6, -7), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function draft(): AiDraft
    {
        return AiDraft::query()->withoutGlobalScopes()->where('state', 'proposed')->sole();
    }

    public static function run(): AiRun
    {
        return AiRun::query()->withoutGlobalScopes()->orderByDesc('id')->firstOrFail();
    }

    /**
     * Every text of a script in one language, in its order: [field, body, origin].
     *
     * @return list<array{string, string, string}>
     */
    public static function texts(WaveScript $script, string $language = 'en'): array
    {
        $out = [];
        foreach (WaveScriptHook::query()->withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get()->values() as $i => $hook) {
            foreach (DB::table('wave_script_hook_texts')->where('hook_id', $hook->id)->where('language', $language)->orderBy('field')->get() as $t) {
                $out[] = ['hook_'.($i + 1).'_'.$t->field, (string) $t->body, (string) $t->origin];
            }
        }
        foreach (WaveScriptLine::query()->withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get()->values() as $i => $line) {
            foreach (DB::table('wave_script_line_texts')->where('line_id', $line->id)->where('language', $language)->get() as $t) {
                $out[] = ['line_'.($i + 1), (string) $t->body, (string) $t->origin];
            }
        }

        return $out;
    }

    /** @return list<WaveConcept> */
    public static function concepts(): array
    {
        return array_values(WaveConcept::query()->withoutGlobalScopes()->orderBy('id')->get()->all());
    }

    /** @return list<WaveUsp> */
    public static function usps(): array
    {
        return array_values(WaveUsp::query()->withoutGlobalScopes()->orderBy('id')->get()->all());
    }
}
