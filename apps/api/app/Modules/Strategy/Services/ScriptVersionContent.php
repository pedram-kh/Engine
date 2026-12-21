<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptBroll;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Models\WaveScriptImage;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveScriptLineText;
use Illuminate\Support\Str;

/**
 * The snapshot a SEND freezes (PL-3.3, ruling 6, plan C2). `content` (jsonb, `v: 1`) carries, as sent: the script's number, every
 * language the market shows, each hook (shot type, visual description, audio and overlay text per language, image ids), each line
 * (shot type, visual description, CTA flag, text per language, B-roll rows WITH THEIR CODES AS SENT, image ids) and the brief as read at
 * that moment (persona, USPs, angle, duration, "the overall setting of the video"), and beside the brief the concept ({@see ScriptConcept::frozen()}). `ref` is the live hook or line ulid at send time,
 * so a compare can pair blocks. Images are not copied: each ready live image becomes one version-image row naming the SAME stored
 * objects; the content lists the version-image ulids (made here, before the row exists).
 */
final class ScriptVersionContent
{
    /**
     * @return array{content: array<string, mixed>, images: list<array<string, mixed>>}
     */
    public static function build(WaveScript $script): array
    {
        $languages = ScriptLanguages::allOf($script->market_id);
        $slot = $script->wave_creator_id === null ? null : WaveCreator::query()->whereKey($script->wave_creator_id)->first();
        $brief = ScriptBriefReader::read($script, $slot?->persona_id);
        unset($brief['revision']);

        $ready = WaveScriptImage::query()->where('script_id', $script->id)->where('status', WaveScriptImage::READY)->orderBy('position')->orderBy('id')->get();
        $hookRefs = WaveScriptHook::query()->where('script_id', $script->id)->pluck('ulid', 'id')->all();
        $lineRefs = WaveScriptLine::query()->where('script_id', $script->id)->pluck('ulid', 'id')->all();

        $imageRows = [];
        $imagesOf = [];   // 'hook:<id>' / 'line:<id>' => list of version image ulids
        foreach ($ready as $image) {
            $kind = $image->hook_id !== null ? 'hook' : 'line';
            $ownerId = (int) ($image->hook_id ?? $image->line_id);
            $ref = (string) ($kind === 'hook' ? ($hookRefs[$ownerId] ?? '') : ($lineRefs[$ownerId] ?? ''));
            $ulid = (string) Str::ulid();
            $imageRows[] = [
                'ulid' => $ulid, 'owner_kind' => $kind, 'owner_ref' => $ref, 'position' => $image->position,
                'storage_key' => $image->storage_key, 'thumb_key' => $image->thumb_key, 'original_filename' => $image->original_filename,
                'mime_type' => $image->mime_type, 'size_bytes' => $image->size_bytes,
            ];
            $imagesOf["{$kind}:{$ownerId}"][] = $ulid;
        }

        $hookTexts = WaveScriptHookText::query()->where('script_id', $script->id)->whereIn('language', $languages)->get()->groupBy('hook_id');
        $hooks = [];
        foreach (WaveScriptHook::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get() as $hook) {
            $texts = [WaveScriptHookText::AUDIO => [], WaveScriptHookText::OVERLAY => []];
            foreach ($hookTexts->get($hook->id, []) as $t) {
                if ($t->body !== '') {
                    $texts[$t->field][$t->language] = $t->body;
                }
            }
            $hooks[] = [
                'ref' => $hook->ulid, 'position' => $hook->position, 'letter' => $hook->letter(),
                'shot_type' => $hook->shot_type, 'visual_description' => $hook->visual_description,
                'texts' => $texts, 'images' => $imagesOf["hook:{$hook->id}"] ?? [],
            ];
        }

        $lineTexts = WaveScriptLineText::query()->where('script_id', $script->id)->whereIn('language', $languages)->get()->groupBy('line_id');
        // PL-6.3: a B-roll row carries a stable `ref` (its live ulid) ONLY when the hand-off is on, so content frozen with the flag off is unchanged byte for byte.
        $withBrollRef = HandoffEnabled::active();
        $broll = WaveScriptBroll::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get()->groupBy('line_id');
        $lines = [];
        foreach (WaveScriptLine::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get() as $line) {
            $texts = [];
            foreach ($lineTexts->get($line->id, []) as $t) {
                if ($t->body !== '') {
                    $texts[$t->language] = $t->body;
                }
            }
            $rows = [];
            foreach ($broll->get($line->id, []) as $row) {
                $rows[] = ['code' => ScriptCodes::brollCode($line->position, $row->position), 'position' => $row->position, 'shot_type' => $row->shot_type, 'description' => $row->description]
                    + ($withBrollRef ? ['ref' => $row->ulid] : []);
            }
            $lines[] = [
                'ref' => $line->ulid, 'position' => $line->position, 'number' => ScriptCodes::lineNumber($line->position), 'cta' => (bool) $line->cta,
                'shot_type' => $line->shot_type, 'visual_description' => $line->visual_description,
                'texts' => $texts, 'broll' => $rows, 'images' => $imagesOf["line:{$line->id}"] ?? [],
            ];
        }

        return [
            'content' => [
                'v' => 1,
                'script' => ['number' => $script->number],
                'languages' => $languages,
                'brief' => $brief,
                ScriptConcept::KEY => ScriptConcept::frozen($script),
                'hooks' => $hooks,
                'lines' => $lines,
            ],
            'images' => $imageRows,
        ];
    }
}
