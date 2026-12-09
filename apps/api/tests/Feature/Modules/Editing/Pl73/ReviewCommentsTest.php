<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Services\EditingDrawing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 step b: time-coded comments on one version, with an optional drawing. Who may write (the reviewers and the job's editor), the
 * time bounds against the version's reported length, the text limits, every drawing refusal, the double-click guard, the cap per version
 * and the rate limit, the editor's done tick, edit and remove by the author, the comments of each version in time order.
 * The limits are written out as numbers (20 shapes, 500 pen points, 1000 comments, one second past the end), not read from the
 * constants, so a changed constant turns this file red (break-revert G1).
 */

/** A valid one-shape drawing, with this shape changed. @return array<string, mixed> */
function pl73Drawing(array $shape = [], array $top = []): array
{
    return $top + ['v' => 1, 'shapes' => [$shape + ['type' => 'arrow', 'color' => 'red', 'width' => 2, 'points' => [[0.1, 0.2], [0.5, 0.5]]]]];
}

it('the reviewers (admin, manager, staff) and the job\'s editor comment; the comment holds the time, text, drawing and author', function (): void {
    $w = R::inReview();
    $v = $w['versions'][0];
    foreach (['admin', 'manager', 'staff', 'editor'] as $i => $who) {
        R::comment($w, $v, 1000 * ($i + 1), "Note from {$who}", $w[$who])->assertCreated()
            ->assertJsonPath('data.at_ms', 1000 * ($i + 1))->assertJsonPath('data.author.id', $w[$who]->ulid)
            ->assertJsonPath('data.author.is_editor', $who === 'editor')->assertJsonPath('data.mine', true)->assertJsonPath('data.created', true);
    }
    $c = R::comment($w, $v, 2500, 'With a drawing', null, ['drawing' => pl73Drawing()])->assertCreated();
    expect($c->json('data.drawing'))->toBe(['v' => 1, 'shapes' => [['type' => 'arrow', 'color' => 'red', 'width' => 2, 'points' => [[0.1, 0.2], [0.5, 0.5]]]]]);
    expect(EditingComment::query()->withoutGlobalScopes()->count())->toBe(5);
});

it('another job\'s editor, an editor of another agency and a removed member are refused (404); the job\'s editor gets through (control)', function (): void {
    $w = R::inReview();
    $v = $w['versions'][0];
    R::comment($w, $v, 1000, 'x', $w['editor2'])->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
    R::comments($w, $v, $w['editor2'])->assertNotFound();
    $b = F::sent();
    $other = str_replace($w['agency']->ulid, $b['agency']->ulid, F::url($w, "/versions/{$v}/comments"));
    F::as($b['admin'])->postJson($other, ['request_id' => 'req-other-agency-1', 'at_ms' => 1, 'body' => 'x'])->assertNotFound();
    expect(EditingComment::query()->withoutGlobalScopes()->count())->toBe(0);
    R::comment($w, $v, 1000, 'x', $w['editor'])->assertCreated();
    R::comments($w, $v, $w['editor'])->assertOk()->assertJsonCount(1, 'data.comments');
});

it('the time is from 0 to the reported length plus one second; outside is editing.time_outside with the bound', function (): void {
    $w = R::inReview();
    $v = $w['versions'][0];
    R::comment($w, $v, -1)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.time_outside');
    R::comment($w, $v, R::LENGTH_MS + 1000 + 1)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.time_outside')
        ->assertJsonPath('errors.0.meta.max_ms', R::LENGTH_MS + 1000);
    // the bounds themselves are allowed
    R::comment($w, $v, 0)->assertCreated();
    R::comment($w, $v, R::LENGTH_MS + 1000)->assertCreated();
});

it('the text is 1 to 2000 characters, control characters out; anything else is refused', function (): void {
    $w = R::inReview();
    $v = $w['versions'][0];
    R::comment($w, $v, 10, str_repeat('a', 2001))->assertStatus(422)->assertJsonPath('errors.0.meta.field', 'body');
    R::comment($w, $v, 10, "\u{0007}\u{0008}")->assertStatus(422)->assertJsonPath('errors.0.meta.field', 'body');
    F::as($w['manager'])->postJson(F::url($w, "/versions/{$v}/comments"), ['request_id' => 'req-no-body-0001', 'at_ms' => 10])->assertStatus(422);
    $ok = R::comment($w, $v, 10, str_repeat('a', 2000))->assertCreated();
    expect(mb_strlen((string) $ok->json('data.body')))->toBe(2000);
});

it('every drawing refusal has its reason; a valid drawing of each shape and colour is kept (control)', function (array $drawing, string $reason): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 10, 'x', null, ['drawing' => $drawing])->assertStatus(422)
        ->assertJsonPath('errors.0.code', 'editing.drawing_invalid')->assertJsonPath('errors.0.meta.reason', $reason);
    expect(EditingComment::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'a list, not an object' => [[1, 2], 'not_an_object'],
    'an unknown top key' => [pl73Drawing([], ['extra' => 1]), 'unknown_key'],
    'no version' => [['shapes' => pl73Drawing()['shapes']], 'version'],
    'version 2' => [pl73Drawing([], ['v' => 2]), 'version'],
    'no shapes' => [['v' => 1, 'shapes' => []], 'shapes'],
    'an unknown shape key' => [pl73Drawing(['label' => 'x']), 'unknown_key'],
    'an unknown shape' => [pl73Drawing(['type' => 'star']), 'unknown_shape'],
    'an unknown colour' => [pl73Drawing(['color' => 'purple']), 'unknown_colour'],
    'a hex colour' => [pl73Drawing(['color' => '#ff0000']), 'unknown_colour'],
    'width 0' => [pl73Drawing(['width' => 0]), 'width'],
    'width 4' => [pl73Drawing(['width' => 4]), 'width'],
    'one point' => [pl73Drawing(['points' => [[0.1, 0.1]]]), 'points'],
    'three points on an arrow' => [pl73Drawing(['points' => [[0.1, 0.1], [0.2, 0.2], [0.3, 0.3]]]), 'too_many_points'],
    'a point of three numbers' => [pl73Drawing(['points' => [[0.1, 0.1, 0.1], [0.2, 0.2]]]), 'points'],
    'a text coordinate' => [pl73Drawing(['points' => [['0.1', 0.1], [0.2, 0.2]]]), 'points'],
    'x below 0' => [pl73Drawing(['points' => [[-0.01, 0.1], [0.2, 0.2]]]), 'point_outside'],
    'y above 1' => [pl73Drawing(['points' => [[0.1, 1.01], [0.2, 0.2]]]), 'point_outside'],
    'too many shapes' => [['v' => 1, 'shapes' => array_fill(0, 21, pl73Drawing()['shapes'][0])], 'too_many_shapes'],
    'a pen of too many points' => [pl73Drawing(['type' => 'pen', 'points' => array_fill(0, 501, [0.5, 0.5])]), 'too_many_points'],
    'too large' => [['v' => 1, 'shapes' => array_fill(0, 3, ['type' => 'pen', 'color' => 'red', 'width' => 1, 'points' => array_fill(0, 500, [0.123456, 0.654321])])], 'too_large'],
]);

it('a drawing at the limits is kept: 20 shapes, a pen of 500 points, every shape and colour, positions 0 and 1', function (): void {
    $w = R::inReview();
    $shapes = [];
    foreach (EditingDrawing::TYPES as $i => $type) {
        $shapes[] = ['type' => $type, 'color' => EditingDrawing::COLORS[$i], 'width' => 1 + ($i % 3), 'points' => [[0, 0], [1, 1]]];
    }
    $shapes[] = ['type' => 'pen', 'color' => 'white', 'width' => 3, 'points' => array_fill(0, 500, [0.5, 0.5])];
    R::comment($w, $w['versions'][0], 10, 'x', null, ['drawing' => ['v' => 1, 'shapes' => $shapes]])->assertCreated();
    R::comment($w, $w['versions'][0], 10, 'y', null, ['drawing' => ['v' => 1, 'shapes' => array_fill(0, 20, $shapes[0])]])->assertCreated();
    expect(EditingDrawing::shapeCount(EditingComment::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail()->drawing))->toBe(5);
});

it('the same request id twice makes one comment (a double click); another person\'s request id is refused', function (): void {
    $w = R::inReview();
    $v = $w['versions'][0];
    $first = R::comment($w, $v, 10, 'Once', null, ['request_id' => 'req-double-click-1'])->assertCreated()->assertJsonPath('data.created', true);
    R::comment($w, $v, 10, 'Once', null, ['request_id' => 'req-double-click-1'])->assertCreated()->assertJsonPath('data.created', false)->assertJsonPath('data.id', $first->json('data.id'));
    expect(EditingComment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', AuditAction::EditingCommentAdded->value)->count())->toBe(1);
    R::comment($w, $v, 10, 'Theirs', $w['staff'], ['request_id' => 'req-double-click-1'])->assertStatus(422);
    // control: a new request id is a new comment
    R::comment($w, $v, 10, 'Twice', null, ['request_id' => 'req-double-click-2'])->assertCreated()->assertJsonPath('data.created', true);
    expect(EditingComment::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('a version holds at most 1000 comments (editing.limit_reached); another version still takes one (control)', function (): void {
    $w = R::inReview();
    $v = R::ad($w['ads'][0])->current_version_id;
    $job = R::job($w);
    $rows = [];
    for ($i = 0; $i < 1000; $i++) {
        $rows[] = ['ulid' => (string) Str::ulid(), 'agency_id' => $job->agency_id, 'job_id' => $job->id, 'ad_id' => R::ad($w['ads'][0])->id, 'ad_version_id' => $v,
            'author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'at_ms' => $i, 'body' => 'x', 'request_id' => "req-cap-{$i}", 'created_at' => now(), 'updated_at' => now()];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        EditingComment::query()->insert($chunk);
    }
    R::comment($w, $w['versions'][0], 10)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.limit_reached');
    R::comment($w, $w['versions'][1], 10)->assertCreated();
});

it('the rate limit: 30 comments a minute per person, the 31st is 429; another person is not held (control)', function (): void {
    $w = R::inReview();
    RateLimiter::clear('editing-comments:'.$w['manager']->id);
    for ($i = 0; $i < 30; $i++) {
        R::comment($w, $w['versions'][0], $i)->assertCreated();
    }
    R::comment($w, $w['versions'][0], 31)->assertStatus(429);
    R::comment($w, $w['versions'][0], 31, 'x', $w['staff'])->assertCreated();
});

it('the author edits and removes their comment; anyone else is refused; a removed comment keeps its place with no text', function (): void {
    $w = R::inReview();
    $id = (string) R::comment($w, $w['versions'][0], 100, 'First words')->json('data.id');
    F::as($w['staff'])->patchJson(F::url($w, "/comments/{$id}"), ['body' => 'Not mine'])->assertNotFound();
    F::as($w['editor'])->deleteJson(F::url($w, "/comments/{$id}"))->assertNotFound();
    F::as($w['manager'])->patchJson(F::url($w, "/comments/{$id}"), ['body' => 'Second words', 'drawing' => pl73Drawing()])->assertOk()
        ->assertJsonPath('data.body', 'Second words')->assertJsonPath('data.at_ms', 100);
    expect(EditingComment::query()->withoutGlobalScopes()->firstOrFail()->edited_at)->not->toBeNull();
    F::as($w['manager'])->deleteJson(F::url($w, "/comments/{$id}"))->assertOk();
    $row = R::comments($w, $w['versions'][0])->assertOk()->json('data.comments.0');
    expect($row['removed'])->toBeTrue()->and($row['body'])->toBeNull()->and($row['drawing'])->toBeNull()->and($row['at_ms'])->toBe(100);
    F::as($w['manager'])->patchJson(F::url($w, "/comments/{$id}"), ['body' => 'Back'])->assertNotFound();
});

it('only the job\'s editor ticks a comment as done (not needed to resubmit); a reviewer is refused; the tick is undone', function (): void {
    $w = R::inReview();
    $id = (string) R::comment($w, $w['versions'][0], 100)->json('data.id');
    foreach (['admin', 'manager', 'staff', 'editor2'] as $who) {
        F::as($w[$who])->postJson(F::url($w, "/comments/{$id}/done"))->assertNotFound();
    }
    expect(EditingComment::query()->withoutGlobalScopes()->firstOrFail()->done_at)->toBeNull();
    F::as($w['editor'])->postJson(F::url($w, "/comments/{$id}/done"))->assertOk()->assertJsonPath('data.done', true);
    F::as($w['editor'])->postJson(F::url($w, "/comments/{$id}/done"))->assertOk()->assertJsonPath('data.done', true);   // idempotent
    expect(EditingComment::query()->withoutGlobalScopes()->firstOrFail()->done_by_user_id)->toBe($w['editor']->id);
    F::as($w['editor'])->deleteJson(F::url($w, "/comments/{$id}/done"))->assertOk()->assertJsonPath('data.done', false);
});

it('each version keeps its own comments, in time order; an older version is read only', function (): void {
    $w = R::inReview();
    [$ad, $v1] = [$w['ads'][0], $w['versions'][0]];
    R::comment($w, $v1, 5000, 'later');
    R::comment($w, $v1, 1000, 'earlier');
    R::comment($w, $v1, 1000, 'same time, second');
    R::changes($w, $ad, $v1)->assertOk();
    $v2 = R::reupload($w, $ad);
    R::comment($w, $v2, 200, 'on v2', $w['editor'])->assertCreated();
    expect(array_column(R::comments($w, $v1)->assertOk()->json('data.comments'), 'body'))->toBe(['earlier', 'same time, second', 'later'])
        ->and(array_column(R::comments($w, $v2)->assertOk()->json('data.comments'), 'body'))->toBe(['on v2'])
        ->and(R::comments($w, $v1)->json('data.version.current'))->toBeFalse();
    R::comment($w, $v1, 100)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.version_not_current');
    // the review payload switches versions by ?version=
    $review = R::review($w, null, $v1)->assertOk();
    expect($review->json('data.ads.0.shown_version'))->toBe($v1)->and(count($review->json('data.ads.0.comments')))->toBe(3);
});

it('no comment on an approved ad (editing.ad_locked) or once every ad is approved (editing.round_closed)', function (): void {
    $w = R::inReview();
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    R::comment($w, $w['versions'][0], 10)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_locked');
    R::comment($w, $w['versions'][1], 10)->assertCreated();   // control: an ad still in review
    R::approveAll($w);
    R::comment($w, $w['versions'][1], 10)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.round_closed');
});

it('the audit row of a comment holds ids, the time, a length and a shape count; never the text or the drawing', function (): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 1234, 'Secret words here', null, ['drawing' => pl73Drawing()])->assertCreated();
    $row = AuditLog::query()->where('action', AuditAction::EditingCommentAdded->value)->sole();
    $meta = F::meta($row);
    // PL-8: + `audience` (`internal` for every comment of this page).
    expect(array_keys($meta))->toEqualCanonicalizing(['job_id', 'ad_id', 'ad_version_id', 'comment_id', 'round', 'at_ms', 'body_length', 'shape_count', 'audience'])
        ->and($meta['audience'])->toBe('internal')
        ->and($meta['at_ms'])->toBe(1234)->and($meta['body_length'])->toBe(17)->and($meta['shape_count'])->toBe(1)
        ->and(json_encode($row->toArray()))->not->toContain('Secret');
});
