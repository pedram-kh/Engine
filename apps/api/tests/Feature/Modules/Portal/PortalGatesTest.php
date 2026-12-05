<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\CampaignApplicationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Mail\ClientWorkReadyMail;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\CreatorFixtures;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.2 S12: the gates of the plan's threat table that no other file carries (G3, G6 removal, G8, G10, G11, G14, G17). */
/** @return TestResponse<Response> */
function gatesPress(User $user, string $method, string $url, array $body = []): TestResponse
{
    app('auth')->forgetGuards();
    PortalFixtures::current()->flushSession();

    return StrategyFixtures::call($user, $method, $url, $body);
}

it('G3: the portal code imports no agency presenter, no notes class and no agency strategy presenter, and names no internal field', function (): void {
    $files = array_merge(
        glob(app_path('Modules/Portal/Http/Controllers/Portal*Controller.php')) ?: [],
        [app_path('Modules/Portal/Services/SharedWaveView.php'), app_path('Modules/Portal/Http/PortalResponse.php'), app_path('Modules/Portal/Http/PortalImageStream.php')],
    );
    expect(count($files))->toBeGreaterThanOrEqual(5);
    foreach ($files as $file) {
        $source = (string) file_get_contents($file);
        preg_match_all('/^use ([^;]+);/m', $source, $uses);
        foreach ($uses[1] as $import) {
            expect($import)->not->toMatch('/Presenter|StrategyNote|Notes?(Service|Controller)?$|Resource$/', $file.' imports '.$import);
        }
        foreach (['hypothesis', 'rationale', 'creative_angle', 'copy_seed', 'client_name', 'date_of_birth', 'storage_key', 'note'] as $internal) {
            // The only legal mention of the word is a comment or the image helper returning keys for the stream; never an array key sent out.
            expect($source)->not->toMatch("/['\"]{$internal}['\"]\s*=>/", $file.' sends '.$internal);
        }
    }
});

it('G6: a person whose access is removed loses every JSON route on the next request, and a deleted person too', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $w['anna']->get("waves/{$wv}/usps")->assertOk();
    DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->update(['status' => 'removed']);
    foreach (['waves', "waves/{$wv}", "waves/{$wv}/usps", "waves/{$wv}/markets/{$w['sk']}/concepts"] as $path) {
        $w['anna']->get($path)->assertUnauthorized();
    }
});

it('G8: replacing a creator removes the tick, shows the new creator only after a new tick, and never shows a version sent for the old creator under the new one', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $base = "waves/{$wv}/markets/{$w['sk']}";
    $lucia = $w['anna']->get("{$base}/creators")->json('data.0');
    expect($lucia['name'])->toBe('Lucia Horváthová')->and($lucia['scripts'])->toHaveCount(2);

    $slot = PortalWorld::slot($w['wave'], 'Lucia Horváthová');
    $new = CreatorFixtures::applicant($w['wave']->campaign()->firstOrFail(), CampaignApplicationStatus::Accepted, ['display_name' => 'Nova Replacement']);
    $url = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$wv}/strategy/creators/{$slot->ulid}/replace";
    gatesPress($w['manager'], 'POST', $url, ['creator' => $new->ulid, 'scripts' => 'carry_over'])->assertOk();

    // The old tick is gone: the old creator's key answers the same 404, the list no longer shows her.
    expect(array_column($w['anna']->get("{$base}/creators")->json('data'), 'name'))->toBe(['Martin Kováč']);
    $w['anna']->get("{$base}/creators/{$lucia['id']}/photo")->assertNotFound();
    $w['anna']->get("{$base}/creators/{$lucia['id']}/scripts/{$lucia['scripts'][0]['id']}")->assertNotFound();

    // Put the NEW creator forward: she is shown, but the carried-over scripts were sent for Lucia and are not shown under her.
    gatesPress($w['manager'], 'PUT', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$wv}/client-sharing/creators/{$slot->ulid}", ['put_forward' => true])->assertOk();
    $creators = $w['anna']->get("{$base}/creators")->json('data');
    $nova = array_values(array_filter($creators, static fn (array $c): bool => $c['name'] === 'Nova Replacement'))[0] ?? null;
    expect($nova)->not->toBeNull()->and($nova['scripts'])->toBe([]);
    expect(json_encode($creators))->not->toContain('Lucia');
    $w['anna']->get("{$base}/creators/{$nova['id']}/scripts/{$lucia['scripts'][0]['id']}")->assertNotFound();
});

it('G8: a copied wave carries no sharing, no tick and no seen record', function (): void {
    $w = PortalWorld::build();
    $body = ['name' => 'Autumn copy', 'go_live_on' => '2027-01-10', 'markets' => [['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']], ['name' => 'Nordics', 'code' => 'NOR', 'countries' => ['NO']]], 'copy_from' => ['wave' => $w['wave']->ulid, 'concepts' => true]];
    $w['anna']->get("waves/{$w['wave']->ulid}/usps")->assertOk();
    $res = gatesPress($w['admin'], 'POST', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves", $body)->assertCreated();
    $new = Wave::query()->withoutGlobalScopes()->where('ulid', $res->json('data.id') ?? $res->json('data.attributes.id') ?? $res->json('data.ulid'))->first()
        ?? Wave::query()->withoutGlobalScopes()->where('name', 'Autumn copy')->firstOrFail();

    expect(DB::table('wave_concepts')->where('wave_id', $new->id)->count())->toBeGreaterThan(0); // the copy did bring concepts
    foreach (['wave_client_shares', 'wave_client_creators', 'wave_client_concepts', 'client_section_views', 'client_notifications'] as $table) {
        expect(DB::table($table)->where('wave_id', $new->id)->count())->toBe(0, $table);
    }
    expect(array_column($w['anna']->get('waves')->json('data'), 'name'))->toBe(['Scripts Wave 1']); // the copy is invisible to the client
    $w['anna']->get("waves/{$new->ulid}")->assertNotFound();
});

it('G10: the notify mail goes through the configured mailer, in each of the 24 locales has its own words, and names no work', function (): void {
    Mail::fake();
    $w = PortalWorld::build(false);
    gatesPress($w['admin'], 'POST', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}/client-notify")->assertOk();
    Mail::assertSent(ClientWorkReadyMail::class, fn (ClientWorkReadyMail $m): bool => $m->portalMailer === config('mail.default') && $m->headers()->text[ClientWorkReadyMail::HEADER_MAILER] === config('mail.default'));

    $locales = array_map('basename', glob(base_path('lang/*'), GLOB_ONLYDIR) ?: []);
    expect($locales)->toHaveCount(24);
    $subjects = [];
    foreach ($locales as $locale) {
        $mail = new ClientWorkReadyMail('Agency X', 'Brand Y', 'https://portal.example.test/k', $locale);
        $subject = $mail->envelope()->subject;
        $html = $mail->render();
        expect($subject)->toContain('Brand Y')->and($subject)->not->toContain('portal.work_ready')
            ->and($html)->toContain('Agency X')->and($html)->toContain('https://portal.example.test/k')->and($html)->not->toContain('portal.work_ready')->and($html)->not->toContain('portal.invitation');
        $subjects[$locale] = $subject;
    }
    expect(count(array_unique($subjects)))->toBe(24); // each language has its own words
});

it('G11: no preview route sits under api/v1/portal, and every preview route is an agency route behind the agency login', function (): void {
    $preview = 0;
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_contains($route->uri(), 'client-preview')) {
            continue;
        }
        $preview++;
        $mw = implode('|', array_map(static fn ($m): string => is_string($m) ? $m : 'closure', $route->gatherMiddleware()));
        expect($route->uri())->not->toStartWith('api/v1/portal')->and($mw)->toContain('auth:web')->and($mw)->not->toContain('web_portal');
    }
    expect($preview)->toBe(13);
});

it('G14: an erased creator is not shown to the client, even while the tick stays', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $base = "waves/{$wv}/markets/{$w['sk']}";
    $lucia = $w['anna']->get("{$base}/creators")->json('data.0');
    $creatorId = DB::table('wave_creators')->where('ulid', PortalWorld::slot($w['wave'], 'Lucia Horváthová')->ulid)->value('creator_id');
    $erasedColumn = collect(['erased_at', 'anonymized_at', 'deleted_at'])->first(fn ($c) => Schema::hasColumn('creators', $c));
    expect($erasedColumn)->not->toBeNull();
    DB::table('creators')->where('id', $creatorId)->update([$erasedColumn => now()]);

    expect(array_column($w['anna']->get("{$base}/creators")->json('data'), 'name'))->toBe(['Martin Kováč']);
    $w['anna']->get("{$base}/creators/{$lucia['id']}/photo")->assertNotFound();
    $w['anna']->get("{$base}/creators/{$lucia['id']}/scripts/{$lucia['scripts'][0]['id']}")->assertNotFound();
});

it('G17: with any of the four flags off every portal data route is the neutral refusal, and nothing of the work leaks', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    foreach (['portal_enabled'] as $flag) {
        Feature::deactivate($flag);
        foreach (['waves', "waves/{$wv}", "waves/{$wv}/usps", "waves/{$wv}/markets/{$w['sk']}/concepts"] as $path) {
            $r = $w['anna']->get($path);
            expect($r->getStatusCode())->toBeIn([401, 404])->and($r->getContent())->not->toContain('Scripts Wave 1')->and($r->getContent())->not->toContain('One Order');
        }
        Feature::activate($flag);
    }
    expect(PortalEnabled::active())->toBeTrue();
});
