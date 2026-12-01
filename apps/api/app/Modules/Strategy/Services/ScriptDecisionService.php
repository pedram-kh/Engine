<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
/**
 * The client's decision on a SCRIPT VERSION, recorded by an admin or manager on the client's behalf (PL-3.3, ruling 3).
 * Append-only: a later decision is a new row. A decision on the LATEST version moves the script to Approved or Changes requested
 * (the only way to either); a decision on an older version (a late reply) is recorded and shown on that version but does not move
 * the status. The request names the latest version it saw; a newer one is a 409. Approved needs the client's name (note optional);
 * Changes requested needs the name and a comment. The audit row says that a decision was made, never the name, note or comment.
 */
use App\Modules\Waves\Models\Wave;

final class ScriptDecisionService
{
    /**
     * @param  array{status: string, client_name?: string|null, note?: string|null, comment?: string|null, reason?: string|null, expected_latest_number: int}  $data  cleaned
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
        if ($status === 'approved' && $comment !== null) {
            throw StrategyRuleViolation::decisionInvalid('An approval carries a note, not a comment.');
        }
        if ($status === 'changes_requested' && ($comment === null || $comment === '')) {
            throw StrategyRuleViolation::decisionInvalid("The client's comment is required when changes are requested.");
        }
        if ($status === 'changes_requested') {
            $note = null;
        }

        // PL-5.1 S5: an on-behalf record in the answers table (on an older version it is recorded without a status change).
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw StrategyRuleViolation::decisionInvalid('A reason is required to record an answer on the client\'s behalf.');
        }
        app(ClientAnswerService::class)->script(
            $brand, $wave, $scriptUlid, $number, $status, ClientActor::agency($actor, $reason, $name === '' ? null : $name), $comment ?? $note, null, (int) $data['expected_latest_number'],
        );
        $script = WaveScript::query()->where('wave_id', $wave->id)->where('ulid', $scriptUlid)->firstOrFail();
        $version = WaveScriptVersion::query()->where('script_id', $script->id)->where('number', $number)->firstOrFail();

        return ClientAnswers::scriptNewestOfVersion($version->id) ?? throw StrategyRuleViolation::conflict404();
    }
}
