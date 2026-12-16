<?php

declare(strict_types=1);

namespace Database\Seeders\Guide;

use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use RuntimeException;

/**
 * Stage 06 of the picture guide, "The client approves creators and scripts": the seeder's step "decisions". Ada switches on
 * Creators and Scripts for Slovakia in the share sheet, puts forward every creator of the wave's Slovakia market (Mira Novak, and
 * Lena Varga once stage 05 has added her), and sends Mira's first script to the client (version 1). Vera has decided NOTHING: the
 * portal's pictures (06-01, 06-02) show every creator and the script "Awaiting", and stage 07's step "handoff" is the first answer.
 * The agency's decision boxes (06-03, 06-04) are opened in the pictures and cancelled; nothing is recorded here.
 *
 * In a file of its own so that the helper of stage 06 edits only this file while the helpers of stages 05 and 07 edit theirs
 * (Pedram's ruling of 2026-12-16). Used by Database\Seeders\GuideWalkSeeder, whose properties and private helpers it uses. A
 * private helper added here starts with `s06`. The share and send lines were the first half of the former step "brief", moved
 * unchanged; the put-forward now loops over the market's creators.
 */
trait GuideStage06
{
    private function stepDecisions(): void
    {
        $wave = $this->theWave();
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: no creator in the wave.');
        $market = $this->market($wave);
        // The share sheet's two switches of Slovakia (04-01: Scripts can be switched on only while Creators is on).
        foreach (['creators', 'scripts'] as $section) {
            $this->p73->request($this->admin, 'PUT', $this->url($wave).'/client-sharing/sections', ['section' => $section, 'market' => $market, 'shared' => true]);
        }
        // The sheet's tick of each creator of the market, in the order they joined the wave: Mira first, then Lena (stage 05).
        foreach (self::s06Creators($wave) as $ulid) {
            $this->p73->request($this->admin, 'PUT', $this->url($wave)."/client-sharing/creators/{$ulid}", ['put_forward' => true]);
        }
        // "Send to client" on Mira's script (05-06), confirmed: version 1 is frozen and the script is in Client review.
        $script = WaveScript::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        app(ScriptVersionService::class)->send($this->brand, $wave, $this->admin, $script->ulid);
        $this->flagOn();
    }

    /**
     * The creators of the wave's Slovakia market, by their slot's id (the order they joined the wave).
     *
     * @return list<string>
     */
    private static function s06Creators(Wave $wave): array
    {
        $sk = WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('id');

        $ulids = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('market_id', $sk)->orderBy('id')->pluck('ulid')->map(static fn (mixed $u): string => (string) $u)->all();

        return array_values($ulids);
    }

    /**
     * Whether the example has reached the step "decisions": the creators are shared with the client.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedDecisions(array $ids): bool
    {
        if ($ids['wave'] === null) {
            return false;
        }
        $wave = Wave::query()->withoutGlobalScopes()->where('ulid', $ids['wave'])->value('id');

        return WaveClientShare::query()->withoutGlobalScopes()->where('wave_id', $wave)->where('section', ShareSection::Creators->value)->exists();
    }

    /**
     * The ids stage 06's pictures need beyond GuideWalkSeeder::ids(), by name (null where the example has not got there): the second
     * creator of Slovakia (Lena Varga, from stage 05 on), whose card and place in the portal's list the pictures name.
     *
     * @return array<string, string|null>
     */
    private static function ids06(?Wave $wave, ?WaveCreator $slot): array
    {
        $second = $wave === null ? null : (self::s06Creators($wave)[1] ?? null);

        return ['s06_second_slot' => $second];
    }
}
