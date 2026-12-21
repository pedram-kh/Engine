<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveConceptVersion;
use App\Modules\Strategy\Models\WaveConceptVersionImage;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 (S4, ruling 6): the frozen copy of a concept as it was sent, and the hash that tells "changed since approval".
 *
 * The copy holds ONLY what the client may see (the fields of the client concept card; never the product, hypothesis, payoff, origin
 * or notes). Images are pointers to the same stored objects (nothing is copied); an object is deleted only when no live image row and
 * no copy row points at it ({@see self::heldKeys()}). The hash is the sha256 of the canonical (key-sorted, list order kept) JSON of
 * the content, so it is the same on SQLite and PostgreSQL (tech-debt row 87).
 */
final class ConceptVersions
{
    /**
     * What the client would see now: the content and the ready images (live rows), unsaved.
     *
     * @return array{content: array<string, mixed>, images: list<WaveConceptImage>}
     */
    public static function build(WaveConcept $concept): array
    {
        $concept->loadMissing(['persona', 'chips.usp', 'links']);
        // A list read has the images loaded already: use them (no query per concept), in the same order the query gives.
        $ready = $concept->relationLoaded('images')
            ? $concept->images->filter(static fn (WaveConceptImage $i): bool => $i->status === WaveConceptImage::READY)->sortBy([['position', 'asc'], ['id', 'asc']])->values()
            : WaveConceptImage::query()->where('concept_id', $concept->id)->where('status', WaveConceptImage::READY)->orderBy('position')->orderBy('id')->get();

        $content = [
            'v' => 1,
            'title' => $concept->title,
            'persona' => ['code' => $concept->persona->code, 'title' => $concept->persona->title, 'color_key' => $concept->persona->colorKey()->value],
            'funnel_stage' => $concept->funnel_stage?->value,
            'funnel_note' => $concept->funnel_note,
            'angle' => $concept->angle,
            'primary_message' => $concept->primary_message,
            'hook' => $concept->hook,
            'format_visual' => $concept->format_visual,
            'key_points' => array_values($concept->key_points ?? []),
            'cta' => $concept->cta,
            'usps' => $concept->chips->map(static fn ($chip): array => ['title' => $chip->usp->title, 'color_key' => $chip->usp->color_key->value])->values()->all(),
            'links' => $concept->links->filter(static fn ($l): bool => ConceptLinkRules::isSafeHref($l->url))
                ->map(static fn ($l): array => ['url' => $l->url, 'title' => $l->title])->values()->all(),
            'images' => $ready->map(static fn (WaveConceptImage $i): array => ['ref' => $i->ulid, 'has_thumbnail' => $i->thumb_key !== null])->values()->all(),
        ];

        return ['content' => $content, 'images' => array_values($ready->all())];
    }

    /** @param array<string, mixed> $content */
    public static function hash(array $content): string
    {
        return hash('sha256', (string) json_encode(self::canonical($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** The hash of the live concept as the client would see it now. */
    public static function liveHash(WaveConcept $concept): string
    {
        return self::hash(self::build($concept)['content']);
    }

    public static function latest(WaveConcept $concept): ?WaveConceptVersion
    {
        return WaveConceptVersion::query()->where('concept_id', $concept->id)->orderByDesc('number')->first();
    }

    /** The newest copy of each concept given, keyed by concept id. @param list<int> $conceptIds @return array<int, WaveConceptVersion> */
    public static function latestOf(array $conceptIds): array
    {
        if ($conceptIds === []) {
            return [];
        }
        $out = [];
        foreach (WaveConceptVersion::query()->whereIn('concept_id', $conceptIds)->orderBy('number')->get() as $v) {
            $out[(int) $v->concept_id] = $v;
        }

        return $out;
    }

    /**
     * Freeze the live concept as a NEW copy (the next number). Call inside the wave's transaction with the concept locked.
     * `$reason` is `tick`, `send_new` or `on_behalf`.
     */
    public static function make(Wave $locked, WaveConcept $concept, ?User $by, string $reason): WaveConceptVersion
    {
        $built = self::build($concept);
        $number = (int) WaveConceptVersion::query()->where('concept_id', $concept->id)->max('number') + 1;

        $version = new WaveConceptVersion;
        $version->forceFill([
            'agency_id' => $locked->agency_id, 'brand_id' => $locked->brand_id, 'wave_id' => $locked->id, 'market_id' => $concept->market_id,
            'concept_id' => $concept->id, 'number' => $number, 'content' => $built['content'], 'content_hash' => self::hash($built['content']),
            'made_reason' => $reason, 'made_by_user_id' => $by?->id, 'made_at' => now(),
        ])->save();

        foreach ($built['images'] as $position => $image) {
            $row = new WaveConceptVersionImage;
            $row->forceFill([
                'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'concept_id' => $concept->id, 'version_id' => $version->id,
                'image_ulid' => $image->ulid, 'position' => $position, 'storage_key' => $image->storage_key, 'thumb_key' => $image->thumb_key,
                'mime_type' => $image->mime_type, 'size_bytes' => $image->size_bytes,
            ])->save();
        }

        return $version;
    }

    /** The newest copy when it still equals the live concept, else a new one. */
    public static function ensureCurrent(Wave $locked, WaveConcept $concept, ?User $by, string $reason): WaveConceptVersion
    {
        $latest = self::latest($concept);
        if ($latest !== null && $latest->content_hash === self::liveHash($concept)) {
            return $latest;
        }

        return self::make($locked, $concept, $by, $reason);
    }

    /**
     * The newest copy of each concept with the one before it (null on a first sending), keyed by concept id.
     *
     * @param  list<int>  $conceptIds
     * @return array<int, array{copy: WaveConceptVersion, before: WaveConceptVersion|null}>
     */
    public static function latestTwoOf(array $conceptIds): array
    {
        $out = [];
        if ($conceptIds !== []) {
            foreach (WaveConceptVersion::query()->whereIn('concept_id', $conceptIds)->orderBy('number')->get() as $v) {
                $out[(int) $v->concept_id] = ['copy' => $v, 'before' => $out[(int) $v->concept_id]['copy'] ?? null];
            }
        }

        return $out;
    }

    /**
     * The fields (their names in `content`) that differ between two copies: what the client sees marked after a new sending.
     *
     * @return list<string>
     */
    public static function changedFields(WaveConceptVersion $before, WaveConceptVersion $copy): array
    {
        $old = (array) self::canonical((array) $before->content);
        $new = (array) self::canonical((array) $copy->content);

        return array_values(array_filter(array_diff(array_map('strval', array_keys($new)), ['v']), static fn (string $k): bool => ($old[$k] ?? null) !== $new[$k]));
    }

    /** True when the live concept no longer equals the copy the approval belongs to. */
    public static function changedSince(WaveConcept $concept, ?WaveConceptVersion $copy): bool
    {
        return $copy !== null && $copy->content_hash !== self::liveHash($concept);
    }

    /**
     * Of these object keys, the ones a copy still points at ("held by a copy"): the live row that owns them may go, the object may not.
     * Pass `$copiesGoToo` when the copies are being deleted in the same transaction (the concept is going).
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function heldKeys(array $keys, bool $copiesGoToo = false): array
    {
        if ($keys === [] || $copiesGoToo) {
            return [];
        }
        $held = WaveConceptVersionImage::query()->where(static function ($q) use ($keys): void {
            $q->whereIn('storage_key', $keys)->orWhereIn('thumb_key', $keys);
        })->get(['storage_key', 'thumb_key'])->flatMap(static fn ($r): array => [$r->storage_key, $r->thumb_key])->filter()->all();

        return array_values(array_unique(array_intersect($keys, $held)));
    }

    /** Delete every copy (and its pointers) of a concept. The objects are released by the caller first. */
    public static function purge(int $conceptId): int
    {
        DB::table('wave_concept_version_images')->where('concept_id', $conceptId)->delete();

        return (int) DB::table('wave_concept_versions')->where('concept_id', $conceptId)->delete();
    }

    private static function canonical(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        $isList = array_is_list($v);
        $out = array_map(self::canonical(...), $v);
        if (! $isList) {
            ksort($out);
        }

        return $out;
    }
}
