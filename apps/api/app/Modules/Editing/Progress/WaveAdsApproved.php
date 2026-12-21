<?php

declare(strict_types=1);

namespace App\Modules\Editing\Progress;

use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Strategy\Services\StrategyStepState;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;

/**
 * Staging walk, part 3 (C15, ruling Q11): "All N ads approved by the client on <date>".
 *
 * True only when every ad of the wave is made and approved by the client and no job is open: every creator of the wave has their ads, every
 * job is approved, and the client's newest answer on every ad is yes. That is the last step of the wave's progress list, so it is READ from
 * there ({@see WaveProgressPicture}): this line and that list cannot disagree. The date is the last approval the client sent.
 *
 * One cheap question first (is any job of the wave not approved?), so a wave that is still being worked on costs two small queries. Writes nothing.
 */
final class WaveAdsApproved
{
    /** @return array{count: int, approved_at: string}|null null: not (or not any more) */
    public static function of(Wave $wave, Brand $brand): ?array
    {
        if (! ClientAdReviewEnabled::active()) {
            return null;
        }
        $jobs = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->whereNull('script_removed_at');
        if (! (clone $jobs)->exists() || (clone $jobs)->where('state', '!=', EditingJob::APPROVED)->exists()) {
            return null;
        }
        $facts = WaveProgressFacts::read($wave, $brand);

        return self::from($facts, WaveProgressPicture::build($facts, false));
    }

    /**
     * The same answer for a caller that has the picture already (the Progress page): no query.
     *
     * @param  array<string, mixed>  $facts  {@see WaveProgressFacts::read()}
     * @param  array<string, mixed>  $picture  {@see WaveProgressPicture::build()} of these facts
     * @return array{count: int, approved_at: string}|null
     */
    public static function from(array $facts, array $picture): ?array
    {
        foreach ($picture['steps'] as $step) {
            if ($step['key'] === 'approved' && $step['state'] === StrategyStepState::DONE) {
                $at = self::lastApproval($facts['batches']);

                return $at === null ? null : ['count' => array_sum(array_map(static fn (array $j): int => count($j['ads']), $facts['jobs'])), 'approved_at' => $at];
            }
        }

        return null;
    }

    /** @param  list<array{items: list<array{send: int, word: string|null}>, submissions: list<array{send: int, at: string}>}>  $batches */
    private static function lastApproval(array $batches): ?string
    {
        $last = null;
        foreach ($batches as $b) {
            $at = array_column($b['submissions'], 'at', 'send');
            foreach ($b['items'] as $i) {
                $when = $i['word'] === 'approved' && isset($at[$i['send']]) ? Carbon::parse($at[$i['send']]) : null;
                $last = $when !== null && ($last === null || $when->gt($last)) ? $when : $last;
            }
        }

        return $last?->toIso8601String();
    }
}
