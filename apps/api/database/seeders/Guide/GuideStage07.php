<?php

declare(strict_types=1);

namespace Database\Seeders\Guide;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveHandoffSetting;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Models\Wave;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stage 07 of the picture guide, "The brief and the footage": the seeder's steps
 * - "handoff": Vera approves Mira and her script (Lena Varga, the wave's second creator, is not chosen: Vera decides nothing on her),
 *   and concept 2; Ada marks the strategy's parts complete (ruling 2b of batch D: the finished wave's Progress, 10-01, reads
 *   cleanly). Ada sets the wave's brief dates and its notes for creators. Then she accepts Nina Holub's application (ruling a: a
 *   candidate who is not told, 05-02) and puts her in Slovakia, undecided like Lena. No brief is sent and nobody is told anything yet (07-01 to 07-04).
 * - "brief": Ada sends the brief to Mira, then tells Lena that she was not selected, with a short note (the wave's creators step,
 *   "Tell them they were not selected"). Mira has not opened the brief yet (the pilot 07-05); Lena's job page says so (07-10). Then
 *   Nina is told the same, with no note.
 * - "footage": Mira confirms she has read the brief (unless a picture of the step "brief" did it in the page already: 07-08 presses
 *   "I have read it" as its own moment), uploads a clip for every hook and line, and submits (07-11, 07-12; stage 08 then approves).
 *
 * In a file of its own so that the helper of stage 07 edits only this file while the helpers of stages 05 and 06 edit theirs
 * (Pedram's ruling of 2026-12-16). Used by Database\Seeders\GuideWalkSeeder, whose properties and private helpers it uses. A
 * private helper added here starts with `s07`. The first lines of stepHandoff() and stepBrief() were the second half of the former
 * step "brief", and stepFootage() the first lines of the step "job", moved unchanged. Every action is the product's own call: the
 * portal's services as Vera, the agency's requests through the application kernel as Ada, the creator app's calls as Mira.
 */
trait GuideStage07
{
    /** What Ada writes to Lena when she tells her that she was not selected (07-10); invented, plain text, under 500 characters. */
    public const string S07_LENA_NOTE = 'Thank you for saying yes so quickly. Oatvane chose one creator for this wave. We would like to ask you again for the next one.';

    private function stepHandoff(): void
    {
        $wave = $this->theWave();
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: no creator in the wave.');
        $vera = $this->vera();
        app(ClientAnswerService::class)->creator($this->brand, $wave, $slot->ulid, 'approved', ClientActor::client($vera->id, $vera), null, (string) Str::uuid());
        $script = WaveScript::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        $version = (int) WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $script->id)->max('number');
        $this->flagOn();
        app(ClientAnswerService::class)->script($this->brand, $wave, $script->ulid, $version, 'approved', ClientActor::client($vera->id, $vera), null, (string) Str::uuid());
        $this->flagOn();

        // Ruling 2b of batch D: with the client's approvals, the strategy is closed. Vera approves concept 2 as well ("The machine in the
        // corridor", which has waited since stage 04), in the portal, and Ada marks the USPs, Slovakia's personas and its matrix complete
        // (the button "Mark as complete", 03-15). Concepts have no mark: they are done once every concept of the market is approved. So the
        // finished wave's Progress (10-01) has no part left unmarked. Stages 03 to 06 are photographed before this step and keep "In progress".
        $second = WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('title', self::CONCEPTS[1][2])->firstOrFail();
        $this->asClient(function () use ($wave, $second, $vera): void {
            $copy = (int) (ConceptVersions::latest($second)->number ?? throw new RuntimeException('GuideWalkSeeder: the second concept has no copy.'));
            app(ClientAnswerService::class)->concept($this->brand, $wave, (string) $second->ulid, $copy, 'approved', ClientActor::client($vera->id, $vera), null, (string) Str::uuid());
        });
        $this->flagOn();
        $sk = $this->market($wave);
        foreach (['usps' => '', 'personas' => "?market={$sk}", 'matrix' => "?market={$sk}"] as $step => $query) {
            $this->strategy($wave, 'PUT', "completions/{$step}{$query}");
        }

        $today = CarbonImmutable::today();
        $this->strategy($wave, 'PATCH', 'handoff', [
            'ack_by_on' => $today->addDays(3)->toDateString(), 'film_by_on' => $today->addDays(12)->toDateString(), 'upload_by_on' => $today->addDays(16)->toDateString(),
            'creator_notes' => 'Film in daylight, by a window if you can. Keep the cup in your hand while you speak, with the label towards the camera.',
        ]);

        // Ruling a of 2026-12-16: Ada accepts Nina Holub's application (she applied in stage 02) from the campaign's Applications tab. On a
        // campaign for a wave that makes her a candidate at once, and she is not told (05-02). Ada puts her in Slovakia for the third
        // persona, so that "All remaining candidates" (07-04) lists her with Lena. Vera decides nothing on her.
        $nina = self::s07Nina();
        $application = CampaignApplication::query()->withoutGlobalScopes()->where('campaign_id', $wave->campaign_id)->where('creator_id', $nina?->id)->value('ulid')
            ?? throw new RuntimeException('GuideWalkSeeder: Nina Holub has not applied (stage 02 does it).');
        $campaign = (string) Campaign::query()->withoutGlobalScopes()->whereKey($wave->campaign_id)->value('ulid');
        $this->request($this->admin, 'POST', "/api/v1/agencies/{$this->agency->ulid}/campaigns/{$campaign}/applications/{$application}/accept", []);
        $personas = WavePersona::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->pluck('ulid')->all();
        app(WaveCreatorService::class)->add($this->brand, $wave, $this->admin, $this->market($wave), [(string) $nina?->ulid], (string) $personas[2]);
        $this->flagOn();
    }

    private function stepBrief(): void
    {
        $wave = $this->theWave();
        $slot = self::slotOf($wave) ?? throw new RuntimeException('GuideWalkSeeder: no creator in the wave.');
        app(HandoffSendService::class)->send($this->brand, $wave, $this->agency, $this->admin, $slot->ulid, ['acknowledge_warnings' => true]);
        $this->flagOn();

        // Lena was not chosen: Ada tells her, from Lena's card in the creators step (the box of 07-04), with a note. Her job ends
        // ("not selected"), she is told in the app and by e-mail, and her page says so (07-10). Vera is not told.
        $lena = self::s07LenaSlot($wave) ?? throw new RuntimeException('GuideWalkSeeder: Lena Varga is not in the wave (stage 05 puts her there).');
        $this->strategy($wave, 'POST', "creators/{$lena->ulid}/not-selected", ['note' => self::S07_LENA_NOTE]);
        $this->flagOn();
        // Then Nina, with no note: she had never been told she was accepted, and now her application reads as not selected.
        $nina = self::s07NinaSlot($wave) ?? throw new RuntimeException('GuideWalkSeeder: Nina Holub is not in the wave (the step "handoff" puts her there).');
        $this->strategy($wave, 'POST', "creators/{$nina->ulid}/not-selected", []);
        $this->flagOn();
    }

    private function stepFootage(): void
    {
        $who = $this->mira();
        // 07-08 (a picture of the step "brief") presses "I have read it" in the page itself, as its own moment: then it is done already.
        if (! $this->s07Acknowledged($who['slot'])) {
            $this->p73->request($who['user'], 'POST', "/api/v1/creators/me/assignments/{$who['assignment']}/brief/acknowledge");
        }
        $this->fillFootage($who);
        app(FootageSubmitService::class)->submit($who['creator'], $who['user'], $who['assignment'], true);
        $this->flagOn();
    }

    /** Whether Mira has confirmed that she has read her brief ("I have read it"). */
    private function s07Acknowledged(WaveCreator $slot): bool
    {
        return HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNotNull('acknowledged_at')->exists();
    }

    /** Nina Holub, the creator who applied (ruling a), or null before stage 02 makes her. */
    private static function s07Nina(): ?Creator
    {
        $user = User::query()->where('email', 'nina'.self::DOMAIN)->value('id');

        return $user === null ? null : Creator::query()->withoutGlobalScopes()->where('user_id', $user)->first();
    }

    /** Nina's place in the wave (the step "handoff"), or null before that. */
    private static function s07NinaSlot(Wave $wave): ?WaveCreator
    {
        $nina = self::s07Nina();

        return $nina === null ? null : WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $nina->id)->first();
    }

    /** Lena Varga's place in the wave (stage 05 adds her after Mira), or null before that. */
    private static function s07LenaSlot(Wave $wave): ?WaveCreator
    {
        $user = User::query()->where('email', 'lena'.self::DOMAIN)->value('id');
        $creator = $user === null ? null : Creator::query()->withoutGlobalScopes()->where('user_id', $user)->value('id');

        return $creator === null ? null : WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator)->first();
    }

    /**
     * Whether the example has reached the step "handoff": the wave's brief dates are set.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedHandoff(array $ids): bool
    {
        if ($ids['wave'] === null) {
            return false;
        }
        $wave = Wave::query()->withoutGlobalScopes()->where('ulid', $ids['wave'])->value('id');

        return WaveHandoffSetting::query()->withoutGlobalScopes()->where('wave_id', $wave)->whereNotNull('ack_by_on')->exists();
    }

    /**
     * Whether the example has reached the step "footage": Mira's footage is submitted (or, later, under review or approved).
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedFootage(array $ids): bool
    {
        if ($ids['slot'] === null) {
            return false;
        }
        $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', WaveCreator::query()->withoutGlobalScopes()->where('ulid', $ids['slot'])->value('id'))->value('id');

        return $brief !== null && FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief)->whereIn('state', FootageSubmission::SUBMITTED_STATES)->exists();
    }

    /**
     * The ids stage 07's pictures need beyond GuideWalkSeeder::ids(), by name (null where the example has not got there): Lena
     * Varga's place in the wave (her card in the creators step, 07-04) and her job on the campaign (her page, 07-10); Nina Holub's place
     * and job (her messages with the agency, 05-02).
     *
     * @return array<string, string|null>
     */
    private static function ids07(?Wave $wave, ?WaveCreator $slot): array
    {
        $lena = $wave === null ? null : self::s07LenaSlot($wave);
        $assignment = $lena === null || $wave === null ? null : CampaignAssignment::query()->withoutGlobalScopes()
            ->where('campaign_id', $wave->campaign_id)->where('creator_id', $lena->creator_id)->orderByDesc('id')->value('ulid');

        $nina = self::s07Nina();
        $ninaAssignment = $nina === null || $wave === null ? null : CampaignAssignment::query()->withoutGlobalScopes()
            ->where('campaign_id', $wave->campaign_id)->where('creator_id', $nina->id)->orderByDesc('id')->value('ulid');

        return ['lena_slot' => $lena?->ulid, 'lena_assignment' => $assignment === null ? null : (string) $assignment,
            'nina_creator' => $nina?->ulid, 'nina_slot' => $wave === null ? null : self::s07NinaSlot($wave)?->ulid, 'nina_assignment' => $ninaAssignment === null ? null : (string) $ninaAssignment];
    }
}
