<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Waves\Models\Wave;

/**
 * The client's decision on a SCRIPT VERSION, recorded by an admin or manager on the client's behalf (PL-3.3, ruling 3).
 * Append-only: a later decision is a new row. A decision on the LATEST version moves the script to Approved or Changes requested
 * (the only way to either); a decision on an older version (a late reply) is recorded and shown on that version but does not move
 * the status. The request names the latest version it saw; a newer one is a 409. Approved needs the client's name (note optional);
 * Changes requested needs the name and a comment. The audit row says that a decision was made, never the name, note or comment.
 */
final class ScriptDecisionService
{
    /**
     * @param  array{status: string, client_name: string, note?: string|null, comment?: string|null, expected_latest_number: int}  $data  cleaned
     */
    public function record(Brand $brand, Wave $wave, User $actor, string $scriptUlid, int $number, array $data): WaveScriptDecision
    {
        StrategyGuard::assertBrandWritable($brand);

        $status = $data['status'];
        $name = $data['client_name'] ?? '';
        $note = $data['note'] ?? null;
        $comment = $data['comment'] ?? null;
        if (! in_array($status, ['approved', 'changes_requested'], true)) {
            throw StrategyRuleViolation::decisionInvalid('A decision is Approved or Changes requested.');
        }
        if ($name === '') {
            throw StrategyRuleViolation::decisionInvalid("The client's name is required.");
        }
        if ($status === 'approved' && $comment !== null) {
            throw StrategyRuleViolation::decisionInvalid('An approval carries a note, not a comment.');
        }
        if ($status === 'changes_requested' && ($comment === null || $comment === '')) {
            throw StrategyRuleViolation::decisionInvalid("The client's comment is required when changes are requested.");
        }
        if ($status === 'changes_requested') {
            $note = null;
        }

        return ScriptGuard::transaction($wave, function (Wave $locked) use ($actor, $scriptUlid, $number, $data, $status, $name, $note, $comment): WaveScriptDecision {
            $script = ScriptGuard::lockedScript($locked, $scriptUlid);
            $latest = (int) WaveScriptVersion::query()->where('script_id', $script->id)->max('number');
            $version = WaveScriptVersion::query()->where('script_id', $script->id)->where('number', $number)->first();
            if ($version === null) {
                throw StrategyRuleViolation::conflict404();
            }
            if ($latest !== (int) $data['expected_latest_number']) {
                throw StrategyRuleViolation::scriptVersionChanged($latest);
            }

            $decision = new WaveScriptDecision;
            $decision->forceFill([
                'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'script_id' => $script->id,
                'version_id' => $version->id, 'status' => $status, 'client_name' => $name, 'note' => $note, 'comment' => $comment,
                'source' => 'agency', 'recorded_by_user_id' => $actor->id, 'recorded_at' => now(),
            ])->save();

            $onLatest = $number === $latest;
            if ($onLatest) {
                ScriptStatusService::apply($locked, $script, $status === 'approved' ? ScriptStatus::Approved : ScriptStatus::ChangesRequested, $actor);
            }

            Audit::log(
                action: AuditAction::WaveScriptDecided,
                actor: $actor,
                subject: $script,
                // Literal keys. Never the client's name, note or comment (they are a third party's words).
                metadata: [
                    'wave' => $locked->ulid, 'market' => ScriptGuard::marketUlid($script), 'script' => $script->ulid, 'version' => $number,
                    'status' => $status, 'has_note' => $note !== null, 'has_comment' => $comment !== null, 'on_latest' => $onLatest,
                ],
                agencyId: $locked->agency_id,
            );

            return $decision;
        });
    }
}
