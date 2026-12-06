<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptVersionService;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/**
 * PL-6.3: a wave whose creator has been SENT the brief (PL-6.2), with the in-memory store bound, and the calls a creator's app makes
 * (list, start, send the parts, finish, submit) and an agency person's review calls.
 */
final class Pl63Fixtures
{
    /** The file-backed store of the two-connection proofs (a child process sees the same one). */
    public static function fileStore(): FileFootageStorage
    {
        $dir = sys_get_temp_dir().'/pl63-store-'.bin2hex(random_bytes(4));
        $store = new FileFootageStorage($dir);
        app()->instance(FootageStorage::class, $store);

        return $store;
    }

    public static function store(): FakeFootageStorage
    {
        $store = new FakeFootageStorage;
        app()->instance(FootageStorage::class, $store);

        return $store;
    }

    /** @return array<string, mixed> a Pl62Fixtures::ready() world after Send, plus `store`, `user`, `brief` */
    public static function sent(array $creatorAttrs = [], ?Creator $creator = null, int $lines = 0, int $broll = 0, bool $refless = false, bool $acknowledged = true): array
    {
        $store = self::store();
        $w = $lines === 0 ? Pl62Fixtures::ready($creatorAttrs, [], $creator) : self::readyWithLines($creatorAttrs, $creator, $lines, $broll, $refless);
        Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot']), [])->assertCreated();
        $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $w['slot']->id)->firstOrFail();
        if ($acknowledged) {
            // The creator has read the brief (the server refuses a clip before that, A2).
            $brief->forceFill(['acknowledged_at' => now()])->save();
        }

        return $w + ['store' => $store, 'user' => $w['creator']->user()->firstOrFail(), 'brief' => $brief];
    }

    /**
     * Like {@see Pl62Fixtures::ready()}, but the one script also has `$lines` lines, each with `$broll` B-roll shots, before it is sent to
     * the client and approved.
     *
     * @return array<string, mixed>
     */
    public static function readyWithLines(array $creatorAttrs, ?Creator $creator, int $lines, int $broll, bool $refless = false): array
    {
        $w = CreatorFixtures::world();
        Pl62Fixtures::allFlags();
        $w['wave']->forceFill(['go_live_on' => CarbonImmutable::today()->addDays(40)->toDateString()])->save();
        $creator ??= Creator::factory()->approved()->create($creatorAttrs + ['is_discoverable' => true]);
        $assignment = CreatorFixtures::assign($w['campaign'], $creator, AssignmentStatus::Contracted);
        $slot = CreatorFixtures::slot($w, $creator);

        $script = ScriptFixtures::script($slot);
        foreach (ScriptFixtures::hooksOf($script) as $hook) {
            ScriptFixtures::text($hook, 'audio', 'Hello there');
        }
        for ($i = 1; $i <= $lines; $i++) {
            ScriptFixtures::line($script, $i, "Line {$i}", $broll);
        }
        if ($refless) {
            // A version frozen BEFORE the hand-off existed: its B-roll rows carry no ref.
            Feature::deactivate(HandoffEnabled::NAME);
        }
        $version = app(ScriptVersionService::class)->send($w['brand'], $w['wave'], $w['admin'], $script->ulid);
        Pl62Fixtures::allFlags();
        app(ClientAnswerService::class)->script($w['brand'], $w['wave'], $script->ulid, $version->number, 'approved', ClientActor::agency($w['admin'], 'The client said yes by phone.'));
        Pl62Fixtures::approveCreator($w, $slot);

        return $w + ['creator' => $creator, 'slot' => $slot, 'assignment' => $assignment, 'script' => $script->refresh()];
    }

    public static function creatorUrl(array $w, string $suffix = ''): string
    {
        return "/api/v1/creators/me/assignments/{$w['assignment']->ulid}/footage".$suffix;
    }

    public static function agencyUrl(array $w, string $suffix = '', ?WaveCreator $slot = null): string
    {
        return CreatorFixtures::url($w, ($slot ?? $w['slot'])->ulid.'/footage'.$suffix);
    }

    public static function as(User $user): TestCase
    {
        return Pl62Fixtures::as($user);
    }

    /** @return list<array<string, mixed>> the slots the creator sees (`data.slots`) */
    /**
     * A1: the agency's review as one entry per FILE (a block's video, then its voice), each carrying its block's kind, code and spec.
     * `$w`'s agency GET answers one entry per BLOCK with its two files.
     *
     * @return list<array<string, mixed>>
     */
    public static function reviewFiles(array $w, string $as = 'admin'): array
    {
        $out = [];
        foreach (self::as($w[$as])->getJson(self::agencyUrl($w))->assertOk()->json('data.slots') as $block) {
            foreach (['video', 'voice'] as $lane) {
                if ($block[$lane] !== null) {
                    $out[] = array_merge(array_diff_key($block, ['video' => 1, 'voice' => 1]), $block[$lane], ['lane' => $lane, 'block' => $block['id'], 'block_state' => $block['state']]);
                }
            }
        }

        return $out;
    }

    public static function slots(array $w): array
    {
        return self::as($w['user'])->getJson(self::creatorUrl($w))->assertOk()->json('data.slots');
    }

    /**
     * Start, send the parts and finish the clip of one slot, as the creator's app would. Returns the finish response's `data`.
     *
     * @return array<string, mixed>
     */
    public static function upload(array $w, string $slotUlid, ?string $bytes = null, string $name = 'take1.mp4'): array
    {
        $bytes ??= Pl63Video::bytes();
        $start = self::as($w['user'])->postJson(self::creatorUrl($w, "/slots/{$slotUlid}/uploads"), ['size' => strlen($bytes), 'filename' => $name, 'mime' => 'video/mp4', 'last_modified' => 1700000000000])->assertCreated();
        $clip = (string) $start->json('data.clip');
        $uploadId = $w['store']->uploadIdFor(self::clipRow($clip)->object_key);
        $part = 1;
        for ($offset = 0; $offset < strlen($bytes); $offset += 16_777_216, $part++) {
            $w['store']->putPart((string) $uploadId, $part, substr($bytes, $offset, 16_777_216));
        }

        return self::as($w['user'])->postJson(self::creatorUrl($w, "/uploads/{$clip}/complete"))->assertOk()->json('data');
    }

    /** Uploads one clip for EVERY slot she can see, and submits. */
    public static function fillAndSubmit(array $w): void
    {
        foreach (self::slots($w) as $slot) {
            if ($slot['state'] === 'empty' && $slot['required'] === true) {
                self::upload($w, $slot['id']);
            }
        }
        self::as($w['user'])->postJson(self::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertOk();
    }

    public static function submission(array $w): FootageSubmission
    {
        return FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $w['brief']->id)->firstOrFail();
    }

    public static function slotRow(string $ulid): FootageSlot
    {
        return FootageSlot::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
    }

    public static function clipRow(string $ulid): FootageClip
    {
        return FootageClip::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
    }
}
