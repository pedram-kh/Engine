<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Resources;

use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ScriptConcept;
use Illuminate\Support\Collection;

/**
 * The payloads of a script's versions (PL-3.3). A version is read in the SAME shape the live script screen reads, so one renderer
 * can draw both: hooks and lines with their texts, B-roll with the codes AS SENT, the brief as it was, and images whose urls hang on
 * the VERSION's own routes (they stream the same stored object as the live image, or the object that was shared when it was sent).
 * The decisions recorded on a version are listed with the free text they hold; a scrubbed comment reads `comment_removed`.
 */
final class ScriptVersionPresenter
{
    /**
     * The list of a script's versions, newest first. Fixed number of queries whatever the number of versions.
     *
     * @return list<array<string, mixed>>
     */
    public static function list(WaveScript $script): array
    {
        $versions = WaveScriptVersion::query()->where('script_id', $script->id)->orderByDesc('number')->get();
        $decisions = ClientAnswers::scriptDecisionsOfScript($script->id)->groupBy('version_id');
        $users = User::query()->whereIn('id', $versions->pluck('sent_by_user_id')->filter()->unique()->all())->pluck('name', 'id');
        $creators = Creator::query()->whereIn('id', $versions->pluck('creator_id')->unique()->all())->get()->keyBy('id');

        return array_values($versions->map(static fn (WaveScriptVersion $v): array => self::summary($v, $script, $users->all(), $creators->get($v->creator_id), $decisions->get($v->id, collect())))->all());
    }

    /**
     * One version with its snapshot and its decisions.
     *
     * @return array<string, mixed>
     */
    public static function one(WaveScriptVersion $version, WaveScript $script): array
    {
        $users = User::query()->whereIn('id', array_filter([$version->sent_by_user_id]))->pluck('name', 'id')->all();
        $decisions = ClientAnswers::scriptDecisionsOfVersion($version->id);
        $creator = Creator::query()->find($version->creator_id);

        return self::summary($version, $script, $users, $creator, $decisions) + [
            'snapshot' => self::snapshot($version, $script),
            'decisions' => self::decisions($decisions),
        ];
    }

    /**
     * @param  array<int, string>  $users
     * @param  Collection<int, WaveScriptDecision>  $decisions
     * @return array<string, mixed>
     */
    private static function summary(WaveScriptVersion $v, WaveScript $script, array $users, ?Creator $creator, Collection $decisions): array
    {
        $latest = $decisions->last();

        return [
            'id' => $v->ulid,
            'number' => $v->number,
            'sent_at' => $v->sent_at->toIso8601String(),
            'sent_by' => ['name' => $v->sent_by_user_id === null ? null : ($users[$v->sent_by_user_id] ?? null)],
            // "Sent for Lucia": the creator the script had when it was sent; the screen says so when it is not the script's current one.
            'creator' => $creator === null ? null : ScriptPresenter::creator($creator),
            'for_current_creator' => $v->creator_id === $script->creator_id,
            'script_revision' => $v->script_revision,
            'decision' => $latest === null ? null : ['status' => $latest->status, 'client_name' => $latest->client_name, 'recorded_at' => $latest->recorded_at->toIso8601String()],
            'decisions_count' => $decisions->count(),
        ];
    }

    /**
     * @param  Collection<int, WaveScriptDecision>  $decisions
     * @return list<array<string, mixed>>
     */
    private static function decisions(Collection $decisions): array
    {
        $users = User::query()->whereIn('id', $decisions->pluck('recorded_by_user_id')->filter()->unique()->all())->pluck('name', 'id');

        return array_values($decisions->map(static fn (WaveScriptDecision $d): array => [
            ...ClientAnswers::whoOf($d),
            'id' => $d->ulid,
            'status' => $d->status,
            'client_name' => $d->client_name,
            'note' => $d->note,
            'comment' => $d->comment,
            // Changes requested always had a comment: a null one has been scrubbed (erasure), and the screen says so.
            'comment_removed' => $d->status === 'changes_requested' && $d->comment === null,
            'source' => $d->source,
            'recorded_by' => ['name' => $d->recorded_by_user_id === null ? null : ($users[$d->recorded_by_user_id] ?? null)],
            'recorded_at' => $d->recorded_at->toIso8601String(),
        ])->all());
    }

    /**
     * The frozen content in the live shape.
     *
     * @return array<string, mixed>
     */
    private static function snapshot(WaveScriptVersion $version, WaveScript $script): array
    {
        $c = $version->content;
        $base = ScriptPresenter::scriptBase($script).'/versions/'.$version->number;
        $images = WaveScriptVersionImage::query()->where('version_id', $version->id)->orderBy('position')->orderBy('id')->get()->keyBy('ulid');

        $imageOut = static function (array $ids) use ($images, $base): array {
            $out = [];
            foreach ($ids as $id) {
                $row = $images->get($id);
                if ($row === null) {
                    continue;
                }
                $out[] = [
                    'id' => $row->ulid, 'position' => $row->position, 'original_filename' => $row->original_filename, 'mime_type' => $row->mime_type,
                    'size_bytes' => $row->size_bytes, 'has_thumbnail' => $row->thumb_key !== null,
                    'file_url' => $base.'/images/'.$row->ulid.'/file',
                    'thumbnail_url' => $row->thumb_key !== null ? $base.'/images/'.$row->ulid.'/thumbnail' : null,
                ];
            }

            return $out;
        };

        $hooks = [];
        foreach ((array) ($c['hooks'] ?? []) as $h) {
            $hooks[] = [
                'id' => $h['ref'], 'position' => $h['position'], 'letter' => $h['letter'], 'shot_type' => $h['shot_type'], 'visual_description' => $h['visual_description'],
                'texts' => ['audio' => $h['texts']['audio'] ?? [], 'overlay' => $h['texts']['overlay'] ?? []],
                'images' => $imageOut((array) ($h['images'] ?? [])),
            ];
        }
        $lines = [];
        foreach ((array) ($c['lines'] ?? []) as $l) {
            $lines[] = [
                'id' => $l['ref'], 'position' => $l['position'], 'number' => $l['number'], 'cta' => $l['cta'], 'shot_type' => $l['shot_type'],
                'visual_description' => $l['visual_description'], 'texts' => $l['texts'] ?? [], 'broll' => $l['broll'] ?? [],
                'images' => $imageOut((array) ($l['images'] ?? [])),
            ];
        }

        return [
            'number' => $c['script']['number'] ?? $script->number,
            'languages' => $c['languages'] ?? ['en'],
            'brief' => $c['brief'] ?? null,
            // The concept as it was when this version was sent; null on a version from before concepts.
            'concept' => $c[ScriptConcept::KEY] ?? null,
            'hooks' => $hooks,
            'lines' => $lines,
        ];
    }
}
