<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageStorage;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * PL-7.1: a wave whose creator's footage is SENT (PL-6.3 fixtures), the six flags on, and an editor, a manager and a staff member of the
 * same agency. `approved()` uploads, submits and approves every clip, which makes the editing job(s).
 */
final class Pl71Fixtures
{
    public static function allFlags(): void
    {
        Pl62Fixtures::allFlags();
        Feature::activate(EditingEnabled::NAME);
    }

    /** @return array<string, mixed> a Pl63Fixtures::sent() world plus `editor`, `editor2`, `manager`, `staff` */
    public static function sent(int $lines = 0, int $broll = 0): array
    {
        // A second world in one test: the tenancy of the first request must not scope the new agency's board columns.
        app(TenancyContext::class)->forget();
        self::allFlags();
        // A second world in one test keeps the first world's in-memory store: services resolved by the first world hold it.
        $previous = app()->resolved(FootageStorage::class) ? app(FootageStorage::class) : null;
        $w = Pl63Fixtures::sent(lines: $lines, broll: $broll);
        if ($previous instanceof FakeFootageStorage) {
            self::bindStore($previous);
            $w['store'] = $previous;
        }
        self::allFlags();

        return $w + [
            'editor' => User::factory()->agencyEditor($w['agency'])->createOne(),
            'editor2' => User::factory()->agencyEditor($w['agency'])->createOne(),
            'manager' => User::factory()->agencyManager($w['agency'])->createOne(),
            'staff' => User::factory()->agencyStaff($w['agency'])->createOne(),
        ];
    }

    /** @return array<string, mixed> the metadata of an audit row (every editing row has one) */
    public static function meta(AuditLog $row): array
    {
        return $row->metadata ?? throw new \RuntimeException("Audit row {$row->id} has no metadata.");
    }

    /**
     * The ids of the files of every footage block of a job page (`data.footage`).
     *
     * @return list<string>
     */
    public static function fileIds(mixed $footage): array
    {
        $out = [];
        foreach (is_array($footage) ? $footage : [] as $block) {
            foreach (is_array($block) && is_array($block['files'] ?? null) ? $block['files'] : [] as $file) {
                if (is_array($file) && is_string($file['id'] ?? null)) {
                    $out[] = $file['id'];
                }
            }
        }

        return $out;
    }

    /** @return array<string, mixed> `sent()` with every clip uploaded, submitted and approved; plus `job` */
    public static function approved(int $lines = 0, int $broll = 0): array
    {
        $w = self::sent($lines, $broll);
        self::submitAndApprove($w);

        return $w + ['job' => self::job($w)];
    }

    /** @param  array<string, mixed>  $w */
    public static function submitAndApprove(array $w, bool $held = false): void
    {
        Pl63Fixtures::fillAndSubmit($w);
        self::approveAll($w, $held);
    }

    /**
     * Staging walk, part 4: like {@see self::approved()}, with the new job as the product makes it: HELD, for the agency to give out.
     *
     * @return array<string, mixed>
     */
    public static function held(int $lines = 0, int $broll = 0): array
    {
        $w = self::sent($lines, $broll);
        self::submitAndApprove($w, held: true);

        return $w + ['job' => self::job($w)];
    }

    /**
     * The jobs of this world are then as jobs made BEFORE the hold (no `held_at`: in the pool at once), which is what every test of the pool,
     * the editor's work and the review starts from. With `held: true` they stay as the product makes them.
     *
     * @param  array<string, mixed>  $w
     */
    public static function approveAll(array $w, bool $held = false): void
    {
        foreach (Pl63Fixtures::reviewFiles($w) as $file) {
            if ($file['clip'] !== null && $file['state'] === 'uploaded') {
                self::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$file['clip']['id']}/approve"))->assertOk();
            }
        }
        if (! $held) {
            EditingJob::query()->withoutGlobalScopes()->where('brief_id', $w['brief']->id)->whereNull('released_at')->update(['held_at' => null]);
        }
    }

    /** @param  array<string, mixed>  $w */
    public static function job(array $w): EditingJob
    {
        return EditingJob::query()->withoutGlobalScopes()->where('brief_id', $w['brief']->id)->orderBy('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $w */
    public static function jobs(array $w): int
    {
        return EditingJob::query()->withoutGlobalScopes()->where('brief_id', $w['brief']->id)->count();
    }

    public static function fresh(EditingJob $job): EditingJob
    {
        return EditingJob::query()->withoutGlobalScopes()->whereKey($job->id)->firstOrFail();
    }

    /** @param  array<string, mixed>  $w */
    public static function url(array $w, string $suffix = ''): string
    {
        return "/api/v1/agencies/{$w['agency']->ulid}/editing".$suffix;
    }

    /** @param  array<string, mixed>  $w */
    public static function jobUrl(array $w, EditingJob $job, string $suffix = ''): string
    {
        return self::url($w, "/jobs/{$job->ulid}".$suffix);
    }

    /** Signed in, with the six flags armed again (the array Pennant store is flushed by processed sync jobs). */
    public static function as(User $user): TestCase
    {
        self::allFlags();
        app(TenancyContext::class)->forget();

        return Pl61Current::test()->actingAs($user);
    }

    /**
     * Claim the job as the editor.
     *
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function claim(array $w, EditingJob $job, ?User $editor = null): TestResponse
    {
        return self::as($editor ?? $w['editor'])->postJson(self::jobUrl($w, $job, '/claim'));
    }

    /**
     * @param  TestResponse<Response>  $r
     */
    public static function body(TestResponse $r): string
    {
        return (string) preg_replace('/"(id|request_id)":"[0-9A-Z]{26}"/', '"$1":"-"', (string) $r->getContent());
    }

    private static function bindStore(FakeFootageStorage $store): void
    {
        app()->instance(FootageStorage::class, $store);
    }
}
