<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Services\BrandFileUploadService;
use App\Modules\Creators\Database\Factories\CreatorFactory;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Waves\Features\WavesEnabled;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Pennant\Events\FeatureRetrieved;
use Laravel\Pennant\Feature;
use Tests\Support\Pick;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 GATES. Who may read or write the answers, the question comments and the uploads; the flag; the one-brand-no-query rule.
 * The portal routes name no brand, agency or person: the brand is the signed-in person's, so these tests prove it from the outside with
 * a person of ANOTHER brand of the same agency (Dora) and a person of ANOTHER agency (Ines), each with a questionnaire of their own.
 */

/** A signed-in person of another brand (or agency) with a questionnaire of their own. */
function qgOther(array $w, string $email, string $agencyAdminKey, string $brandName): PortalClient
{
    $brand = Brand::query()->withoutGlobalScopes()->where('name', $brandName)->firstOrFail()
        ?? throw new RuntimeException('no brand');
    $other = ['agency' => $brand->agency, 'brand' => $brand] + $w;
    StrategyFixtures::call($w[$agencyAdminKey], 'POST', QuestionnaireWorld::url($other, 'questionnaire/send'))->assertOk();
    $c = new PortalClient(PortalFixtures::current());
    $c->signIn(PortalClient::keyOf($brand), $email)->assertOk();
    app('auth')->forgetGuards();

    return $c;
}

/** @return array<int, string> every portal questionnaire route as "METHOD uri" with the parameters filled with a well-formed stranger id */
function qgPortalRoutes(): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $r) {
        if (! str_starts_with($r->uri(), 'api/v1/portal/questionnaire')) {
            continue;
        }
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            $out[] = $m.' '.preg_replace('/\{[a-z]+\}/', '01JZZZZZZZZZZZZZZZZZZZZZZZ', substr($r->uri(), strlen('api/v1/portal/')));
        }
    }
    sort($out);

    return $out;
}

it('with the flag off every portal questionnaire route is the SAME fixed 404 as a stranger id, and no row is written', function (): void {
    $w = QuestionnaireWorld::build(send: true, flag: true);
    $routes = qgPortalRoutes();
    expect(count($routes))->toBe(16);
    $stranger = $w['anna']->get('questionnaire/files/01JZZZZZZZZZZZZZZZZZZZZZZZ/download');
    $stranger->assertNotFound();
    $fixed = $stranger->getContent();

    Feature::deactivate(ClientOnboardingEnabled::NAME);
    $before = [DB::table('brand_questionnaire_answers')->count(), DB::table('brand_questionnaire_comments')->count(), DB::table('brand_questionnaire_uploads')->count()];
    foreach ($routes as $line) {
        [$method, $path] = explode(' ', $line, 2);
        $r = $method === 'GET'
            ? $w['anna']->get($path)
            : $w['anna']->post($path, ['value' => ['text' => 'x'], 'revision' => 0, 'body' => 'x', 'request_id' => (string) Str::uuid(), 'name' => 'a.pdf', 'bytes' => 10]);
        expect($r->getStatusCode())->toBe(404, "{$line} was open with the flag off")->and($r->getContent())->toBe($fixed, "{$line} body differs");
    }
    expect([DB::table('brand_questionnaire_answers')->count(), DB::table('brand_questionnaire_comments')->count(), DB::table('brand_questionnaire_uploads')->count()])->toBe($before);
});

it('with the flag off the agency routes are closed too, and the portal flag alone is not enough', function (): void {
    $w = QuestionnaireWorld::build(send: false, flag: false);
    foreach ([['GET', 'questionnaire'], ['POST', 'questionnaire/send'], ['PUT', 'client-settings/booking-link'], ['PUT', 'client-settings/contacts'], ['GET', 'questionnaire/comments']] as [$m, $s]) {
        StrategyFixtures::call($w['admin'], $m, QuestionnaireWorld::url($w, $s), ['booking_url' => null])->assertNotFound();
    }
    $w['anna']->get('questionnaire')->assertNotFound();
});

it('another brand\'s person and another agency\'s person can never read or write this brand\'s answers, comments or uploads', function (): void {
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::answer($w['anna'], 'pain_point', ['text' => 'Anna private answer'])->assertOk();
    $file = QuestionnaireWorld::upload($w, $w['anna'], 'guidelines_file', QuestionnaireWorld::PDF, 'anna-secret.pdf')->assertOk()->json('data.id');
    $comment = $w['anna']->post('questionnaire/questions/pain_point/comments', ['body' => 'Anna comment', 'request_id' => (string) Str::uuid()])->assertOk()->json('data.id');
    $start = $w['anna']->post('questionnaire/questions/guidelines_file/files', ['name' => 'open.pdf', 'bytes' => 200, 'mime' => 'application/pdf'])->assertOk()->json('data.upload');

    foreach ([['dora', Pl42WalkSeeder::DORA, 'admin', 'Bolt Snacks'], ['ines', Pl42WalkSeeder::INES, 'otherAdmin', null]] as [$who, $email, $adminKey, $brandName]) {
        $brandName ??= (string) Brand::query()->withoutGlobalScopes()->whereKey(DB::table('client_people')->where('email_normalized', $email)->value('brand_id'))->value('name');
        $c = qgOther($w, $email, $adminKey, $brandName);
        $own = $c->get('questionnaire')->assertOk();
        $dump = json_encode($own->json(), JSON_THROW_ON_ERROR);
        foreach (['Anna private answer', 'anna-secret', 'Anna comment', $file, $comment] as $needle) {
            expect(str_contains($dump, $needle))->toBeFalse("{$who} saw {$needle}");
        }
        expect(json_encode($c->get('questionnaire/comments')->json(), JSON_THROW_ON_ERROR))->not->toContain('Anna comment');
        $c->get("questionnaire/files/{$file}/download")->assertNotFound();
        $c->post("questionnaire/files/{$file}/remove")->assertNotFound();
        $c->post("questionnaire/uploads/{$start}/complete")->assertNotFound();
        $c->post("questionnaire/uploads/{$start}/abort")->assertNotFound();
        $c->post("questionnaire/uploads/{$start}/parts", ['parts' => [1]])->assertNotFound();
        $c->post("questionnaire/comments/{$comment}/edit", ['body' => 'hijack'])->assertNotFound();
        $c->post("questionnaire/comments/{$comment}/resolve")->assertNotFound();
        $c->post("questionnaire/comments/{$comment}/delete")->assertNotFound();
        // their own write does not touch Anna's row
        QuestionnaireWorld::answer($c, 'pain_point', ['text' => 'Their answer'])->assertOk();
    }
    // (a second portal sign-in on the same test client replaces the first session, so the check is made from the agency's side)
    $r = StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'questionnaire'))->assertOk();
    $mine = Pick::row($r->json('data.questions'), 'key', 'pain_point');
    expect(json_encode($mine, JSON_THROW_ON_ERROR))->toContain('Anna private answer')->and(json_encode($mine, JSON_THROW_ON_ERROR))->not->toContain('Their answer');
    expect(DB::table('brand_files')->where('ulid', $file)->whereNull('deleted_at')->exists())->toBeTrue();
});

it('another agency, a creator, staff on a write, and a signed-out caller cannot reach the agency questionnaire routes', function (): void {
    $w = QuestionnaireWorld::build();
    $reads = [['GET', 'questionnaire'], ['GET', 'questionnaire/comments']];
    $writes = [['POST', 'questionnaire/send'], ['PUT', 'client-settings/booking-link'], ['PUT', 'client-settings/contacts']];

    // another agency's admin: the brand is not theirs, so the same 404 as a missing one
    $other = $w;
    foreach (array_merge($reads, $writes) as [$m, $s]) {
        $url = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/{$s}";
        StrategyFixtures::call($w['otherAdmin'], $m, $url, ['booking_url' => 'https://x.example.test'])->assertStatus(404);
        unset($other);
        $other = $w;
    }
    // staff reads but never sends or sets the link
    foreach ($reads as [$m, $s]) {
        StrategyFixtures::call($w['staff'], $m, QuestionnaireWorld::url($w, $s))->assertOk();
    }
    foreach ($writes as [$m, $s]) {
        StrategyFixtures::call($w['staff'], $m, QuestionnaireWorld::url($w, $s), ['booking_url' => 'https://x.example.test'])->assertForbidden();
    }
    // a creator
    $creatorUser = User::factory()->createOne();
    CreatorFactory::new()->approved()->createOne(['user_id' => $creatorUser->id]);
    foreach (array_merge($reads, $writes) as [$m, $s]) {
        expect(StrategyFixtures::call($creatorUser, $m, QuestionnaireWorld::url($w, $s), ['booking_url' => 'https://x.example.test'])->getStatusCode())->toBeIn([403, 404]);
    }
    // signed out
    app('auth')->forgetGuards();
    $this->flushSession();
    foreach (array_merge($reads, $writes) as [$m, $s]) {
        $this->json($m, QuestionnaireWorld::url($w, $s), [])->assertUnauthorized();
    }
});

it('a removed client person loses the portal at once: an open upload cannot be finished and an answer cannot be saved', function (): void {
    $w = QuestionnaireWorld::build();
    $start = $w['anna']->post('questionnaire/questions/guidelines_file/files', ['name' => 'a.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $ulid = (string) DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->value('ulid');
    StrategyFixtures::call($w['admin'], 'DELETE', QuestionnaireWorld::url($w, "client-access/people/{$ulid}/access"))->assertSuccessful();
    $w['anna']->post("questionnaire/uploads/{$start}/complete")->assertStatus(401);
    $w['anna']->post('questionnaire/questions/pain_point/answer', ['value' => ['text' => 'x'], 'revision' => 0])->assertStatus(401);
    $w['anna']->get('questionnaire')->assertStatus(401);
    // the other person is unaffected
    $w['ben']->get('questionnaire')->assertOk();
});

it('a normal campaign, a brand without a portal and the agency\'s files read make no questionnaire query and no read of the flag', function (): void {
    $w = QuestionnaireWorld::build(send: false);
    Feature::activate(WavesEnabled::NAME);
    $read = [];
    Event::listen(FeatureRetrieved::class, static function (FeatureRetrieved $e) use (&$read): void {
        $read[] = $e->feature;
    });
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = $q->sql;
    });
    $base = "/api/v1/agencies/{$w['agency']->ulid}";
    StrategyFixtures::call($w['admin'], 'GET', "{$base}/campaigns")->assertOk();
    StrategyFixtures::call($w['admin'], 'GET', "{$base}/brands")->assertOk();
    StrategyFixtures::call($w['admin'], 'GET', "{$base}/brands/{$w['brand']->ulid}/files")->assertOk();

    $touched = array_values(array_filter($sql, static fn (string $s): bool => str_contains($s, 'brand_questionnaire') || str_contains($s, 'brand_client_settings')));
    expect($touched)->toBe([], 'a normal route queried the questionnaire tables')
        ->and(in_array(ClientOnboardingEnabled::NAME, $read, true))->toBeFalse('a normal route read the onboarding flag');
});

it('the agency\'s Client files take up to 300 MB with the flag on and stay at 100 MB with it off; 300 MB + 1 byte is refused', function (): void {
    $w = QuestionnaireWorld::build(send: false);
    Feature::activate(WavesEnabled::NAME);
    $init = static fn (int $bytes) => StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'files/uploads/init'), ['mime_type' => 'application/pdf', 'declared_bytes' => $bytes, 'file_type' => 'other']);

    $init(314_572_800)->assertSuccessful();
    $init(314_572_801)->assertStatus(422);
    expect(BrandFileUploadService::MAX_BYTES_ONBOARDING)->toBe(314_572_800);
    Feature::deactivate(ClientOnboardingEnabled::NAME);
    $init(104_857_600)->assertSuccessful();
    $init(104_857_601)->assertStatus(422);
});

it('a person whose row says removed is refused even while their session still exists (the status is checked, not only the session)', function (): void {
    $w = QuestionnaireWorld::build();
    $w['anna']->get('questionnaire')->assertOk();
    // The test's own write: the row is flipped without ending the sessions, as in the instant between the portal gate and a write.
    DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->update(['status' => 'removed']);
    $w['anna']->get('questionnaire')->assertStatus(401);
    $w['anna']->post('questionnaire/questions/pain_point/answer', ['value' => ['text' => 'late write'], 'revision' => 0])->assertStatus(401);
    $w['anna']->post('questionnaire/questions/pain_point/comments', ['body' => 'late', 'request_id' => (string) Str::uuid()])->assertStatus(401);
    expect(DB::table('brand_questionnaire_answers')->count())->toBe(0)->and(DB::table('brand_questionnaire_comments')->count())->toBe(0);
});

it('the service itself re-reads the person: a stale object of a removed person, or one carrying another brand\'s id, is refused (not only the session gate)', function (): void {
    $w = QuestionnaireWorld::build();
    $stale = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', Pl42WalkSeeder::ANNA)->firstOrFail();
    $service = app(QuestionnaireService::class);

    // Another brand's id on the object: the stored row says otherwise.
    $other = Brand::factory()->create(['agency_id' => $stale->agency_id]);
    BrandQuestionnaire::query()->create(['agency_id' => $stale->agency_id, 'brand_id' => $other->id, 'definition_version' => 1, 'sent_at' => now()]);
    $liar = clone $stale;
    $liar->brand_id = $other->id;
    expect(fn () => $service->answer($liar, 'pain_point', ['text' => 'x'], 0))->toThrow(QuestionnaireRefused::class);
    expect(DB::table('brand_questionnaire_answers')->count())->toBe(0);

    // The row flips to removed after the object was loaded; the object still says active.
    DB::table('client_people')->where('id', $stale->id)->update(['status' => 'removed']);
    expect($stale->status)->not->toBe('removed');
    expect(fn () => $service->answer($stale, 'pain_point', ['text' => 'x'], 0))->toThrow(QuestionnaireRefused::class);
    expect(DB::table('brand_questionnaire_answers')->count())->toBe(0);
});
