<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;

/**
 * PL-6.2: "Ready to send" for one creator of a wave. The ruling: the client approved THAT creator AND every live script of that creator is
 * Approved (and the creator said yes: the assignment is accepted or contracted). Pure derivation, never stored. Two readers share one
 * rule: the Creators step reads every slot of a wave in a constant number of queries ({@see self::forWave()}), the send reads one slot
 * under the wave lock ({@see self::assess()}).
 */
final class HandoffReadiness
{
    public const string CREATOR_NOT_ACCEPTED = 'creator_not_accepted';

    public const string CLIENT_HAS_NOT_APPROVED_CREATOR = 'client_has_not_approved_creator';

    public const string NO_SCRIPTS = 'no_scripts';

    public const string SCRIPTS_NOT_APPROVED = 'scripts_not_approved';

    public const string ALREADY_SENT = 'already_sent';

    public const string DECLINED = 'declined';

    /**
     * One slot, read now (the send calls this inside the wave lock).
     *
     * @return array{ready: bool, reasons: list<string>}
     */
    public static function assess(WaveCreator $slot, ?CampaignAssignment $assignment, ?HandoffBrief $brief): array
    {
        $latest = ClientAnswers::creatorNewest($slot->id);
        $scripts = WaveScript::query()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->get(['id', 'status']);

        return self::decide($assignment, $brief, $latest?->status === CreatorDecisionStatus::Approved, array_values($scripts->all()));
    }

    /**
     * Every slot of the wave: FOUR queries whatever the number of slots (the brief rows, the live scripts; the decisions and the
     * assignments are loaded by the caller).
     *
     * @param  Collection<int, WaveCreator>  $slots
     * @param  Collection<int, CampaignAssignment>  $assignments  keyed by creator id
     * @param  Collection<int, Collection<int, WaveCreatorDecision>>  $decisions  newest first, keyed by slot id
     * @return array<int, array{ready: bool, reasons: list<string>, brief: HandoffBrief|null}> keyed by slot id
     */
    public static function forWave(Wave $wave, Collection $slots, Collection $assignments, Collection $decisions): array
    {
        $briefs = HandoffBrief::query()->where('wave_id', $wave->id)->get()->keyBy('wave_creator_id');
        $scripts = WaveScript::query()->where('wave_id', $wave->id)->whereNotNull('wave_creator_id')->whereNull('archived_at')->get(['id', 'status', 'wave_creator_id'])->groupBy('wave_creator_id');

        $out = [];
        foreach ($slots as $slot) {
            $latest = ($decisions->get($slot->id) ?? new Collection)->first();
            $out[$slot->id] = self::decide(
                $assignments->get($slot->creator_id),
                $briefs->get($slot->id),
                $latest?->status === CreatorDecisionStatus::Approved,
                array_values(($scripts->get($slot->id) ?? new Collection)->all()),
            ) + ['brief' => $briefs->get($slot->id)];
        }

        return $out;
    }

    /**
     * The rule itself, on rows the caller already read (PL-8X: the wave Progress view reads its scripts and briefs once).
     *
     * @param  list<WaveScript>  $liveScripts
     * @return array{ready: bool, reasons: list<string>}
     */
    public static function decide(?CampaignAssignment $assignment, ?HandoffBrief $brief, bool $clientApprovedCreator, array $liveScripts): array
    {
        if ($brief !== null) {
            return ['ready' => false, 'reasons' => [$brief->declined_at !== null ? self::DECLINED : self::ALREADY_SENT]];
        }

        $reasons = [];
        if ($assignment === null || ! in_array($assignment->status, [AssignmentStatus::Accepted, AssignmentStatus::Contracted], true)) {
            $reasons[] = self::CREATOR_NOT_ACCEPTED;
        }
        if (! $clientApprovedCreator) {
            $reasons[] = self::CLIENT_HAS_NOT_APPROVED_CREATOR;
        }
        if ($liveScripts === []) {
            $reasons[] = self::NO_SCRIPTS;
        } elseif (array_filter($liveScripts, static fn (WaveScript $s): bool => $s->status !== ScriptStatus::Approved) !== []) {
            $reasons[] = self::SCRIPTS_NOT_APPROVED;
        }

        return ['ready' => $reasons === [], 'reasons' => $reasons];
    }
}
