<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptImage;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Waves\Models\Wave;

/**
 * SEND a script to the client (PL-3.3, ruling 6): the ONLY place a version is made. Saving never makes one. A send, in one guarded
 * transaction (wave lock, then script lock): refuses while an upload of the script is still pending or while the script names no concept, freezes the script as version
 * N (the next number), records the version's images as rows that point at the SAME stored objects (nothing is copied, so the send is
 * database-only and cannot half-fail), and moves the script to Client review. Allowed from every status, a second time too (a
 * version 2 supersedes version 1 as "latest"; "Send new version" after an edit).
 */
final class ScriptVersionService
{
    public function send(Brand $brand, Wave $wave, User $actor, string $scriptUlid): WaveScriptVersion
    {
        StrategyGuard::assertBrandWritable($brand);

        return ScriptGuard::transaction($wave, function (Wave $locked) use ($actor, $scriptUlid): WaveScriptVersion {
            $script = ScriptGuard::lockedScript($locked, $scriptUlid);

            $pending = WaveScriptImage::query()->where('script_id', $script->id)->where('status', WaveScriptImage::PENDING)->where('expires_at', '>', now())->count();
            if ($pending > 0) {
                throw StrategyRuleViolation::scriptImagesPending($pending);
            }

            if ($script->concept_id === null) {
                throw StrategyRuleViolation::scriptConceptRequired();
            }

            $built = ScriptVersionContent::build($script);
            $number = (int) WaveScriptVersion::query()->where('script_id', $script->id)->max('number') + 1;

            $version = new WaveScriptVersion;
            $version->forceFill([
                'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'market_id' => $script->market_id, 'script_id' => $script->id,
                'number' => $number, 'script_revision' => $script->revision, 'creator_id' => $script->creator_id,
                'content' => $built['content'], 'sent_by_user_id' => $actor->id, 'sent_at' => now(),
            ])->save();

            foreach ($built['images'] as $image) {
                (new WaveScriptVersionImage)->forceFill($image + [
                    'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'script_id' => $script->id, 'version_id' => $version->id,
                ])->save();
            }

            ScriptStatusService::apply($locked, $script, ScriptStatus::ClientReview, $actor);

            Audit::log(
                action: AuditAction::WaveScriptVersionSent,
                actor: $actor,
                subject: $version,
                metadata: [
                    'wave' => $locked->ulid, 'market' => ScriptGuard::marketUlid($script), 'script' => $script->ulid, 'version' => $number,
                    'hooks' => count($built['content']['hooks']), 'lines' => count($built['content']['lines']), 'images' => count($built['images']),
                    'languages' => count($built['content']['languages']), 'concept' => $built['content'][ScriptConcept::KEY]['id'] ?? null,
                ],
                agencyId: $locked->agency_id,
            );

            return $version;
        });
    }

    /** A version of a script of the wave by number, 404 when there is none (also for an archived script: versions stay readable). */
    public static function find(Wave $wave, string $scriptUlid, int $number): WaveScriptVersion
    {
        $script = WaveScript::query()->where('wave_id', $wave->id)->where('ulid', $scriptUlid)->first();
        $version = $script === null ? null : WaveScriptVersion::query()->where('script_id', $script->id)->where('number', $number)->first();
        if ($version === null) {
            throw StrategyRuleViolation::conflict404();
        }

        return $version;
    }
}
