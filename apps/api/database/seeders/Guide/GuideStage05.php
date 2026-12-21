<?php

declare(strict_types=1);

namespace Database\Seeders\Guide;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptLineService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Support\SeedConcept;
use RuntimeException;

/**
 * Stage 05 of the picture guide, "Creators and scripts": the seeder's step "scripts". Mira joins the wave (Slovakia, the first persona)
 * and accepts; Lena Varga (who accepted the campaign's invite in stage 02) joins Slovakia too, for the second persona; Mira's script is
 * written (three hooks, four lines, English and Slovak); and a first script Ada started for Lena is archived, so that the archived
 * scripts box (05-09) has a row. Lena has no live script: her place in the wave is what stages 06 and 07 need of her.
 *
 * In a file of its own so that the helper of stage 05 edits only this file while the helpers of stages 06 and 07 edit theirs
 * (Pedram's ruling of 2026-12-16). Used by Database\Seeders\GuideWalkSeeder, whose properties and private helpers it uses
 * ($this->p73, $this->admin, $this->brand, theWave(), market(), texts(), flagOn(), ...). A private helper added here starts with
 * `s05` (the traits of one class share one name space). Lines copied from another walk seeder say where they come from.
 */
trait GuideStage05
{
    /** Lena's archived first script (05-09): the brief's angle, what she says in hook A, and its one line. English only. Invented. */
    private const array S05_LENA_SCRIPT = [
        'angle' => 'Five in the morning, and the machine in the corridor',
        'hook' => 'My shift starts at five. Breakfast used to be the machine.',
        'line' => 'Hot water from the tap in the corridor, ninety seconds, done.',
    ];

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
        $personas = WavePersona::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->pluck('ulid')->all();
        app(WaveCreatorService::class)->add($this->brand, $wave, $this->admin, $this->market($wave), [$creator->ulid], (string) $personas[0]);
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)->firstOrFail();
        $this->p73->request(User::query()->findOrFail($creator->user_id), 'POST', "/api/v1/creators/me/assignments/{$assignment->ulid}/accept");
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: Mira is not in the wave.');

        // Lena accepted the campaign's invite in stage 02: Ada puts her in Slovakia too, for the second persona, "The early shift
        // worker". After Mira, so that Mira's place stays the wave's first (slotOf(): the pilots rely on it).
        $lena = Creator::query()->withoutGlobalScopes()->where('user_id', User::query()->where('email', 'lena'.self::DOMAIN)->value('id'))->firstOrFail();
        $lenaSlot = app(WaveCreatorService::class)->add($this->brand, $wave, $this->admin, $this->market($wave), [$lena->ulid], (string) $personas[1])->first()
            ?? throw new RuntimeException('GuideWalkSeeder: Lena was not put in the wave.');

        $script = app(ScriptService::class)->create($this->brand, $wave, $this->admin, $slot->ulid, SeedConcept::for($slot)->ulid);
        app(ScriptService::class)->updateBrief($this->brand, $wave, $this->admin, $script->ulid, ['angle' => 'A morning that is too short', 'setting' => 'A small kitchen, early light', 'duration_seconds' => 30], (int) $script->refresh()->brief_revision);
        $this->texts($wave, $script);

        // Last: the first script Ada started for Lena, in English only, then put away with "Archive script" (05-09). After Mira's, so
        // that Mira's script is the wave's first.
        $this->s05ArchivedScript($wave, $lenaSlot);
        $this->flagOn();
    }

    /** Lena's first script: the brief's angle, hook A and one line, by the editor's own services, then archived ("Archive script"). */
    private function s05ArchivedScript(Wave $wave, WaveCreator $slot): void
    {
        $scripts = app(ScriptService::class);
        $script = $scripts->create($this->brand, $wave, $this->admin, (string) $slot->ulid, SeedConcept::for($slot)->ulid);
        $scripts->updateBrief($this->brand, $wave, $this->admin, $script->ulid, ['angle' => self::S05_LENA_SCRIPT['angle']], (int) $script->refresh()->brief_revision);
        $hook = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->firstOrFail();
        app(ScriptHookService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => ['en' => self::S05_LENA_SCRIPT['hook']]]], (int) $hook->revision);
        app(ScriptLineService::class)->add($this->brand, $wave, $this->admin, $script->ulid);
        $line = WaveScriptLine::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->firstOrFail();
        app(ScriptLineService::class)->update($this->brand, $wave, $this->admin, $script->ulid, $line->ulid, ['texts' => ['en' => self::S05_LENA_SCRIPT['line']]], (int) $line->revision);
        $scripts->archive($this->brand, $wave, $this->admin, $script->ulid);
    }

    /**
     * Whether the example has reached the step "scripts" (GuideWalkSeeder::reached()): Mira's script exists, and Lena's first script,
     * the step's last write, is archived.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedScripts(array $ids): bool
    {
        return $ids['script'] !== null && $ids['lena_archived'] !== null;
    }

    /**
     * The ids stage 05's pictures need beyond GuideWalkSeeder::ids(), by name (null where the example has not got there): Lena's place
     * in the wave and her archived script (05-03, 05-09).
     *
     * @return array<string, string|null>
     */
    private static function ids05(?Wave $wave, ?WaveCreator $slot): array
    {
        $lena = $wave === null ? null : WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)
            ->where('creator_id', Creator::query()->withoutGlobalScopes()->where('user_id', User::query()->where('email', 'lena'.self::DOMAIN)->value('id'))->value('id'))
            ->first();
        $archived = $lena === null ? null : WaveScript::query()->withoutGlobalScopes()->where('creator_id', $lena->creator_id)->where('wave_id', $lena->wave_id)
            ->whereNotNull('archived_at')->orderBy('id')->value('ulid');

        return ['lena_slot' => $lena?->ulid, 'lena_archived' => $archived === null ? null : (string) $archived];
    }
}
