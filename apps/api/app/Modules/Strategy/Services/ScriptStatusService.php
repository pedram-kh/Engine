<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * THE ONLY writer of `wave_scripts.status` (PL-3.3, C1; an architecture test reads the source and refuses any other). A status
 * move is NOT a content change: it never moves `revision`, so "edited since" is not touched by it.
 *
 * Who moves what: the manual moves (`POST .../status`) are Draft to Internal review, Changes requested to Internal review and
 * "back to draft" from any other status; every agency role may make them. Client review comes only from a SEND
 * ({@see ScriptVersionService}); Approved and Changes requested only from a recorded decision ({@see ScriptDecisionService}).
 * Those two call {@see self::apply()} inside their own guarded transaction.
 */
final class ScriptStatusService
{
    /** @var array<string, list<ScriptStatus>> from => the manual targets allowed from it */
    private const MANUAL = [
        'draft' => [ScriptStatus::InternalReview],
        'internal_review' => [ScriptStatus::Draft],
        'client_review' => [ScriptStatus::Draft],
        'changes_requested' => [ScriptStatus::InternalReview, ScriptStatus::Draft],
        'approved' => [ScriptStatus::Draft],
    ];

    /** A manual move, under the wave lock then the script lock. A different current status than `$expectedFrom` is a 409. */
    public function move(Brand $brand, Wave $wave, User $actor, string $scriptUlid, ScriptStatus $to, ScriptStatus $expectedFrom): WaveScript
    {
        StrategyGuard::assertBrandWritable($brand);

        return ScriptGuard::transaction($wave, function (Wave $locked) use ($actor, $scriptUlid, $to, $expectedFrom): WaveScript {
            $script = ScriptGuard::lockedScript($locked, $scriptUlid);
            if ($script->status !== $expectedFrom) {
                throw StrategyRuleViolation::scriptStatusChanged($script->status->value);
            }
            if (! in_array($to, self::MANUAL[$script->status->value], true)) {
                throw StrategyRuleViolation::scriptStatusMoveRefused($script->status->value, $to->value);
            }
            self::apply($locked, $script, $to, $actor);

            return $script;
        });
    }

    /**
     * Write the status (call inside {@see ScriptGuard::transaction()} with the script locked). Writes nothing when it is
     * already `$to`. Never touches `revision`.
     */
    public static function apply(Wave $locked, WaveScript $script, ScriptStatus $to, ?User $actor, ?string $actorType = null, ?Authenticatable $model = null): void
    {
        $from = $script->status;
        if ($from === $to) {
            return;
        }
        $script->status = $to;
        $script->save();

        Audit::log(
            action: AuditAction::WaveScriptStatusChanged,
            actor: $actor ?? $model,
            actorType: $actorType,
            subject: $script,
            metadata: ['wave' => $locked->ulid, 'market' => ScriptGuard::marketUlid($script), 'script' => $script->ulid, 'from_status' => $from->value, 'to_status' => $to->value],
            agencyId: $locked->agency_id,
        );
    }
}
