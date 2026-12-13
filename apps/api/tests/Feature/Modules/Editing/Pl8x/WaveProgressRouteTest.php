<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Waves\Models\Wave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\Pl8xFixtures as X;
use Tests\Support\TableFingerprints;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8X (pl-8x-plan.md §3): `GET /agencies/{a}/brands/{b}/waves/{w}/progress`. Who may read it, the flag, the one 404 for everything
| that is not this agency's wave, what the answer never holds, that it writes nothing, and that its work does not grow with the wave.
*/

beforeEach(function (): void {
    Mail::fake();
});

const PL8X_MISSING = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

/** @return list<string> the SQL of one read by the manager, signed in directly: F::as() would arm the flags again */
function pl8xQueries(array $w, int $status = 200): array
{
    app(TenancyContext::class)->forget();
    $signedIn = Pl61Current::test()->actingAs($w['manager']);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $signedIn->getJson(X::url($w))->assertStatus($status);
    $sql = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $sql;
}

/** A wave with one client round gone through and the new version with the client. */
function pl8xInRound(): array
{
    $w = P::approved();
    X::clientRound($w, (string) P::send($w)->assertCreated()->json('data.id'));

    return $w;
}

it('admin, manager and staff read it; an editor gets the wall\'s 404 and a stranger nothing', function (): void {
    $w = P::approved();
    foreach (['admin', 'manager', 'staff'] as $role) {
        $r = X::progress($w, $w[$role])->assertOk();
        expect($r->json('data.wave'))->toBe(['id' => $w['wave']->ulid, 'name' => $w['wave']->name], $role);
        expect($r->json('data.brand'))->toBe(['id' => $w['brand']->ulid, 'name' => $w['brand']->name], $role);
        // The wave's ads wait to be sent, which is an admin's or a manager's to do.
        expect($r->json('data.next.main.code'))->toBe('send_to_client')->and($r->json('data.next.main.allowed'))->toBe($role !== 'staff');
    }
    X::progress($w, $w['editor'])->assertNotFound();
    X::progress($w, $w['user'] ?? $w['creator']->user()->firstOrFail())->assertStatus(404);
});

it('editing off: 404 not_found, and no table of the Production Line is read', function (): void {
    $w = P::approved();
    $touched = static fn (array $sql): array => array_values(array_filter($sql, static fn (string $q): bool => preg_match('/from "(waves|brands|editing_\w+|client_ad_\w+|wave_\w+|footage_\w+|handoff_\w+)"/', $q) === 1));
    expect($touched(pl8xQueries($w)))->not->toBe([]);   // control
    Feature::deactivate(EditingEnabled::NAME);
    expect($touched(pl8xQueries($w, 404)))->toBe([]);
    $this->actingAs($w['manager'])->getJson(X::url($w))->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
});

it('client ad review off: six steps, no client round, no word about the client', function (): void {
    $w = pl8xInRound();
    expect(X::progress($w)->json('data.steps'))->toHaveCount(8)->and(X::rounds(X::progress($w)))->toBe(['client 1 closed']);   // control
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    $r = X::progress($w)->assertOk();
    expect(P::rows($r->json('data.steps'))->pluck('key')->all())->toBe(['strategy', 'scripts', 'filming', 'footage', 'editing', 'agency_review']);
    expect($r->json('data.rounds'))->toBe([]);
    expect((string) $r->getContent())->not->toContain('client');
});

it('the same 404 for another agency\'s wave, another brand of this agency, and an unknown brand or wave', function (): void {
    $w = P::approved();
    X::progress($w)->assertOk();   // control
    $s = P::strangers($w);
    app(TenancyContext::class)->forget();
    $far = Wave::factory()->create(['agency_id' => $s['otherBrand']->agency_id, 'brand_id' => $s['otherBrand']->id]);
    $second = Wave::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $s['brandB']->id]);
    X::progress($w, brand: $s['brandB']->ulid, wave: $second->ulid)->assertOk();   // control: that wave exists, under its own brand
    $bodies = [];
    foreach ([
        'another agency' => [$s['otherBrand']->ulid, $far->ulid],
        'another agency\'s wave under our brand' => [$w['brand']->ulid, $far->ulid],
        'our wave under our other brand' => [$s['brandB']->ulid, $w['wave']->ulid],
        'our other brand\'s wave under this brand' => [$w['brand']->ulid, $second->ulid],
        'an unknown brand' => [PL8X_MISSING, $w['wave']->ulid],
        'an unknown wave' => [$w['brand']->ulid, PL8X_MISSING],
        'junk' => [$w['brand']->ulid, 'junk'],
    ] as $case => [$brand, $wave]) {
        $r = X::progress($w, brand: $brand, wave: $wave);
        expect($r->getStatusCode())->toBe(404, $case);
        $bodies[$case] = json_encode([$r->json('errors.0.code'), $r->json('errors.0.title'), $r->json('errors.0.detail')]);
    }
    expect(array_unique($bodies))->toHaveCount(1);
});

it('an archived brand\'s wave can still be read, like the wave page itself', function (): void {
    $w = P::approved();
    Brand::query()->withoutGlobalScopes()->whereKey($w['brand']->id)->update(['status' => 'archived']);
    X::progress($w)->assertOk();
});

it('it writes nothing: every row of every table is the same before and after', function (): void {
    $w = pl8xInRound();
    X::progress($w)->assertOk();   // the first request of a person may store their flags
    $before = TableFingerprints::all();
    X::progress($w)->assertOk();
    X::progress($w, wave: PL8X_MISSING)->assertNotFound();
    expect(TableFingerprints::all())->toBe($before);
    DB::table('waves')->where('id', $w['wave']->id)->update(['name' => 'Other']);
    expect(TableFingerprints::all())->not->toBe($before);   // control: one changed word is seen
});

it('the answer holds names of creators and batches only: no editor, no client person, no note, no file name, no link', function (): void {
    $w = pl8xInRound();
    X::sendBack(X::creator($w, 'Vera Second', 'review'));
    $body = (string) X::progress($w)->assertOk()->getContent();
    expect($body)->toContain('Vera Second')->toContain('Spring ads');   // control: what it may hold
    $file = (string) DB::table('editing_ad_versions')->value('original_filename');
    $notes = DB::table('editing_comments')->pluck('body')->merge(DB::table('editing_ad_decisions')->pluck('note'))->filter()->unique()->values()->all();
    expect($file)->not->toBe('')->and($notes)->not->toBe([]);   // control: they are there to leak
    foreach (['Yorick Vane', $w['editor']->email, 'Zelda Quill', 'Ben Ford', P::ZELDA, $w['manager']->name, $file, ...$notes, 'http', 'storage_key', 'Signature'] as $never) {
        expect(str_contains($body, (string) $never))->toBeFalse("the answer holds [{$never}]");
    }
});

it('the number of queries is the same for one creator and one round as for six creators and three client rounds', function (): void {
    $w = pl8xInRound();
    $small = count(pl8xQueries($w));
    $big = P::approved();
    foreach (['Two', 'Three', 'Four', 'Five', 'Six'] as $i => $name) {
        $c = X::creator($big, "Creator {$name}", $i < 3 ? 'approved' : 'review');
        $i < 3 ? P::send($big, "Batch {$name}", [$c['job']->ulid])->assertCreated() : X::sendBack($c);
    }
    $batch = (string) P::send($big, 'Main', [$big['job']->ulid])->assertCreated()->json('data.id');
    foreach (range(1, 3) as $_) {
        X::clientRound($big, $batch);
    }
    $r = X::progress($big)->assertOk();
    expect(X::step($r, 'filming')['total'])->toBe(6)->and(P::rows($r->json('data.rounds'))->where('loop', 'client')->count())->toBe(3);   // control
    $many = count(pl8xQueries($big));
    expect([$small, $many])->toBe([PL8X_QUERIES, PL8X_QUERIES]);
});

/** Everything one read asks the database, four of them the agency and the person's membership (the flags are held in memory in tests). A new query is a decision: change the number with it. */
const PL8X_QUERIES = 38;
