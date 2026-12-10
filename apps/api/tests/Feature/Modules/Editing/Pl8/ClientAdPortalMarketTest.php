<?php

declare(strict_types=1);

use App\Modules\Editing\Models\EditingJob;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * PL-8 Stage 2 Session B (R.5.15 (2)): the Details tab and the folder badge show the creator's market. The portal's overview, folder and
 * item reads carry the market of the creator's slot in the wave (its code and name, which the brand already sees on the wave pages).
 */
it('the overview, the folder and the item carry the market of the creator\'s slot', function (): void {
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $item = P::items($batch)[0];
    $job = EditingJob::query()->withoutGlobalScopes()->findOrFail($item->job_id);
    $slot = WaveCreator::query()->withoutGlobalScopes()->whereKey(HandoffBrief::query()->withoutGlobalScopes()->whereKey($job->brief_id)->value('wave_creator_id'))->firstOrFail();
    $market = WaveMarket::query()->withoutGlobalScopes()->findOrFail($slot->market_id);
    $expected = ['code' => $market->code, 'name' => $market->name];
    expect($market->code)->not->toBe('');

    $zelda = P::client($w);
    $overview = $zelda->get("ads/batches/{$batch}")->assertOk();
    expect($overview->json('data.creators.0.market'))->toBe($expected);
    $folder = (string) $overview->json('data.creators.0.id');
    expect($zelda->get("ads/batches/{$batch}/creators/{$folder}")->assertOk()->json('data.creator.market'))->toBe($expected)
        ->and($zelda->get("ads/items/{$item->ulid}")->assertOk()->json('data.creator.market'))->toBe($expected);

    // Control: another market's code never shows (the read follows the slot, not the wave's first market).
    $other = WaveMarket::query()->withoutGlobalScopes()->where('wave_id', $market->wave_id)->whereKeyNot($market->id)->first();
    if ($other !== null) {
        expect($zelda->get("ads/items/{$item->ulid}")->json('data.creator.market.code'))->not->toBe($other->code);
    }
});
