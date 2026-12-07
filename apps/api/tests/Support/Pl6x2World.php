<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use Database\Seeders\Pl32WalkSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * PL-6X.2: the questionnaire world (Anna and Ben signed in on one brand, the flag on, an in-memory store) plus a person signed in on ANOTHER brand
 * of the same agency (Cora) and one on a brand of ANOTHER agency (Dev). All made-up addresses are on the reserved example.test domain.
 */
final class Pl6x2World
{
    public const string CORA = 'cora@other-brand.example.test';

    public const string DEV = 'dev@other-agency.example.test';

    /**
     * @return array<string, mixed> QuestionnaireWorld::build() plus: otherBrand, cora (PortalClient), coraPerson, otherAgencyBrand, dev (PortalClient)
     */
    public static function build(bool $flag = true): array
    {
        $w = QuestionnaireWorld::build(send: false, flag: $flag);
        Cache::flush();

        $otherBrand = Brand::factory()->create(['agency_id' => $w['agency']->id, 'name' => 'Second Brand']);
        $coraPerson = PortalFixtures::person($otherBrand, 'Cora Client', self::CORA);
        $cora = new PortalClient(PortalFixtures::current());
        $cora->signIn(app(BrandPortalAddress::class)->ensure($otherBrand)->public_key, self::CORA)->assertOk();
        app('auth')->forgetGuards();

        $agencyB = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->firstOrFail();
        $foreignBrand = Brand::factory()->create(['agency_id' => $agencyB->id, 'name' => 'Foreign Brand']);
        PortalFixtures::person($foreignBrand, 'Dev Client', self::DEV);
        $dev = new PortalClient(PortalFixtures::current());
        $dev->signIn(app(BrandPortalAddress::class)->ensure($foreignBrand)->public_key, self::DEV)->assertOk();
        app('auth')->forgetGuards();

        return $w + ['otherBrand' => $otherBrand, 'cora' => $cora, 'coraPerson' => $coraPerson, 'otherAgencyBrand' => $foreignBrand, 'dev' => $dev];
    }

    /**
     * The JSON list at a path of a response, as a real array ([] when there is none), so a test can walk it with types.
     *
     * @param  TestResponse<Response>  $res
     * @return array<array-key, mixed>
     */
    public static function rows(TestResponse $res, string $path): array
    {
        $v = $res->json($path);

        return is_array($v) ? $v : [];
    }

    public static function person(array $w, string $email): ClientPerson
    {
        return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->where('email_normalized', strtolower($email))->firstOrFail();
    }

    /**
     * A Files-page upload through the REAL flow: start, the device's one part, complete. Returns the last response (the start refusal if it refused).
     *
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function upload(array $w, PortalClient $who, string $bytes = QuestionnaireWorld::PDF, string $name = 'brief.pdf', ?string $mime = 'application/pdf', ?string $request = null, mixed $note = null)
    {
        $start = $who->post('files/uploads', ['name' => $name, 'bytes' => strlen($bytes), 'mime' => $mime] + ($request === null ? [] : ['request' => $request]));
        if ($start->status() !== 200) {
            return $start;
        }
        $upload = (string) $start->json('data.upload');
        $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $upload)->value('object_key');
        $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, $bytes);

        return $who->post("files/uploads/{$upload}/complete", $note === null ? [] : ['client_note' => $note]);
    }
}
