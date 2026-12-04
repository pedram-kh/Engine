<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Waves\Features\WavesEnabled;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/**
 * PL-6.2: a wave whose one creator is READY to be sent the brief: an accepted candidate (assignment contracted, no contract), a slot,
 * the client's approval of the creator, and one script with English text, sent to the client and approved at version 1.
 */
final class Pl62Fixtures
{
    public static function allFlags(): void
    {
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, HandoffEnabled::NAME] as $name) {
            Feature::activate($name);
        }
    }

    /**
     * The slot row with this id from the strategy creators response (`data.markets[].slots[]`).
     *
     * @return array<string, mixed>
     */
    public static function slotRow(mixed $markets, string $id): array
    {
        foreach ((array) $markets as $market) {
            foreach ((array) ($market['slots'] ?? []) as $slot) {
                if (($slot['id'] ?? null) === $id) {
                    return $slot;
                }
            }
        }

        throw new \RuntimeException("No slot {$id} in the response.");
    }

    /**
     * The first row of a list whose value at the given dotted path equals the wanted one.
     *
     * @return array<string, mixed>
     */
    public static function rowWhere(mixed $rows, string $path, string $wanted): array
    {
        foreach ((array) $rows as $row) {
            if (data_get($row, $path) === $wanted) {
                return $row;
            }
        }

        throw new \RuntimeException("No row with {$path} = {$wanted}.");
    }

    /**
     * The running test, signed in as the user, with the five flags armed again (the array Pennant store is flushed by every processed
     * sync job; the database store is not).
     */
    public static function as(User $user): TestCase
    {
        self::allFlags();

        return Pl61Current::test()->actingAs($user);
    }

    /**
     * @param  list<string>  $languages
     * @return array<string, mixed> a CreatorFixtures::world() plus `creator`, `slot`, `assignment`, `script`
     */
    public static function ready(array $creatorAttrs = [], array $languages = [], ?Creator $creator = null): array
    {
        $w = CreatorFixtures::world();
        self::allFlags();
        $w['wave']->forceFill(['go_live_on' => CarbonImmutable::today()->addDays(40)->toDateString()])->save();

        $creator ??= Creator::factory()->approved()->create($creatorAttrs + ['is_discoverable' => true]);
        $assignment = CreatorFixtures::assign($w['campaign'], $creator, AssignmentStatus::Contracted);
        $slot = CreatorFixtures::slot($w, $creator);

        if ($languages !== []) {
            ScriptFixtures::languages($w, 'SK', $languages)->assertOk();
        }
        [$script] = self::script($w, $slot, 'Hello there');
        self::approveCreator($w, $slot);

        return $w + ['creator' => $creator, 'slot' => $slot, 'assignment' => $assignment, 'script' => $script];
    }

    /** @return array{0: WaveScript, 1: WaveScriptVersion} a script with English text, sent to the client and approved at its version. */
    public static function script(array $w, WaveCreator $slot, string $english): array
    {
        $script = ScriptFixtures::script($slot);
        foreach (ScriptFixtures::hooksOf($script) as $hook) {
            ScriptFixtures::text($hook, 'audio', $english);
        }
        $version = app(ScriptVersionService::class)->send($w['brand'], $w['wave'], $w['admin'], $script->ulid);
        app(ClientAnswerService::class)->script($w['brand'], $w['wave'], $script->ulid, $version->number, 'approved', ClientActor::agency($w['admin'], 'The client said yes by phone.'));

        return [$script->refresh(), $version];
    }

    /** Changes the English text of a script, sends the new version to the client and has it approved: the script's version 2. */
    public static function newApprovedVersion(array $w, WaveScript $script, string $english, string $comment = 'The client said yes by phone.'): WaveScriptVersion
    {
        foreach (ScriptFixtures::hooksOf($script) as $hook) {
            WaveScriptHookText::query()->where('hook_id', $hook->id)->where('language', 'en')->update(['body' => $english]);
        }
        $version = app(ScriptVersionService::class)->send($w['brand'], $w['wave'], $w['admin'], $script->ulid);
        app(ClientAnswerService::class)->script($w['brand'], $w['wave'], $script->ulid, $version->number, 'approved', ClientActor::agency($w['admin'], $comment), $comment);

        return $version;
    }

    public static function approveCreator(array $w, WaveCreator $slot): void
    {
        app(ClientAnswerService::class)->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', ClientActor::agency($w['admin'], 'The client said yes by phone.'));
    }

    public static function url(array $w, WaveCreator $slot, string $suffix = ''): string
    {
        return CreatorFixtures::url($w, "{$slot->ulid}/brief".$suffix);
    }

    public static function assignment(array $w): CampaignAssignment
    {
        return CampaignAssignment::query()->withoutGlobalScopes()->whereKey($w['assignment']->id)->firstOrFail();
    }
}
