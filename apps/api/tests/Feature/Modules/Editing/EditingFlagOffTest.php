<?php

declare(strict_types=1);

use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Editing\Models\EditingJobMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl61Current;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (j): with `editing_enabled` off, EVERY editing route answers 404 `not_found` for every role, with real ids, before the
 * body is read and with no query of an editing table; with it on, the same calls get through (control). The existing answers of the
 * pages an agency person uses (footage review, the board, the wave's creators) are byte-identical with the flag on and off.
 */

/**
 * Every editing route, as [method, uri with real ids, body].
 *
 * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
 */
function pl71AllRoutes(array $w, string $message, string $upload, string $file): array
{
    // PL-7.2 adds `ad` and `version`, PL-7.3 `comment` (any ulid: with the flag off nothing is looked up; its own test uses real ad and version ids).
    $ids = ['agency' => $w['agency']->ulid, 'job' => $w['job']->ulid, 'message' => $message, 'waveUlid' => $w['wave']->ulid, 'brandUlid' => $w['brand']->ulid, 'upload' => $upload, 'file' => $file, 'ad' => $w['job']->ulid, 'version' => $w['job']->ulid, 'comment' => $w['job']->ulid];
    $out = [];
    /** @var RoutingRoute $route */
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'editing.') || ! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }
        $uri = '/'.preg_replace_callback('/\{(\w+)\}/', static fn (array $m): string => $ids[$m[1]], $route->uri());
        $method = collect($route->methods())->reject(static fn (string $m): bool => $m === 'HEAD')->first();
        $out[] = [(string) $method, $uri, ['revision' => 0, 'body' => 'x', 'request_id' => 'req-off-0001', 'editor' => $w['editor2']->ulid, 'files' => [$w['job']->ulid], 'parts' => [1], 'notes' => 'x', 'due_on' => null,
            'filename' => 'a.mp3', 'size' => 10, 'mime' => null, 'kind' => 'music', 'aspect_ratios' => ['9:16'], 'min_seconds' => null, 'max_seconds' => null, 'subtitles' => null, 'placement' => null, 'end_card' => null, 'edits_due_days_before_go_live' => 10,
            'at_ms' => 0, 'version' => $w['job']->ulid, 'note' => null]];
    }

    return $out;
}

it('with the flag off every one of the 48 editing routes (23 of PL-7.1, 13 of PL-7.2, 12 of PL-7.3 with the walk\'s replies) is 404 not_found for every role, writes nothing and reads no editing table', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    $message = (string) F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/messages'), ['body' => 'q', 'request_id' => 'req-off-0000'])->assertOk()->json('data.id');
    $upload = (string) F::as($w['manager'])->postJson(F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads"), ['filename' => 'a.mp3', 'size' => 10, 'mime' => null, 'kind' => 'music'])->assertCreated()->json('data.upload');
    $routes = pl71AllRoutes($w, $message, $upload, $upload);
    expect($routes)->toHaveCount(48);
    $before = [DB::table('editing_jobs')->get()->toJson(), EditingJobMessage::query()->withoutGlobalScopes()->get()->toJson(), BrandEditingKitFile::query()->withoutGlobalScopes()->get()->toJson()];

    Feature::deactivate(EditingEnabled::NAME);
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = (string) $q->sql;
    });
    foreach (['admin', 'manager', 'staff', 'editor'] as $who) {
        foreach ($routes as [$method, $uri, $body]) {
            Pl61Current::test()->actingAs($w[$who])->json($method, $uri, $body)->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
        }
    }
    expect(array_values(array_filter($sql, static fn (string $s): bool => (bool) preg_match('/editing_job|editing_ad|editing_round|editing_comment|wave_editing|brand_editing/', $s))))->toBe([])
        ->and([DB::table('editing_jobs')->get()->toJson(), EditingJobMessage::query()->withoutGlobalScopes()->get()->toJson(), BrandEditingKitFile::query()->withoutGlobalScopes()->get()->toJson()])->toBe($before);

    // Control: flag on, the reads go through for the right roles.
    F::as($w['editor'])->getJson(F::jobUrl($w, $w['job']))->assertOk();
    F::as($w['admin'])->getJson(F::url($w, '/jobs'))->assertOk();
});

it('the footage review, the board and the wave\'s creators answer byte-identically with the flag on and off (a job exists)', function (): void {
    $w = F::approved();
    $urls = [
        Pl63Fixtures::agencyUrl($w),
        "/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/board",
        CreatorFixtures::url($w),
    ];
    $read = static function () use ($w, $urls): array {
        $out = [];
        foreach ($urls as $url) {
            $out[$url] = F::body(Pl61Current::test()->actingAs($w['admin'])->getJson($url)->assertOk());
        }

        return $out;
    };
    F::allFlags();
    $on = $read();
    F::allFlags();
    Feature::deactivate(EditingEnabled::NAME);
    $off = $read();
    expect($off)->toBe($on);
});
