<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireUpload;
use App\Modules\Portal\Questionnaire\Question;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * PL-6X.1: the PL-4.2 walk world plus the onboarding flag, an in-memory object store, and a second client person (Ben) signed in beside
 * Anna, so every test can ask "what does the OTHER person see". Nothing is written by the tests' own SQL except what a test says it writes.
 */
final class QuestionnaireWorld
{
    public const string ANSWER = 'goal_primary';

    public const string PDF = "%PDF-1.7\n".'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'."\n%%EOF";

    /**
     * @return array{agency: Agency, brand: Brand, admin: User, manager: User, staff: User, otherAdmin: User, key: string, anna: PortalClient, ben: PortalClient, store: FakeFootageStorage, wave: Wave}
     */
    public static function build(bool $send = true, bool $flag = true): array
    {
        $w = PortalWorld::build();
        $store = new FakeFootageStorage;
        app()->instance(FootageStorage::class, $store);
        if ($flag) {
            Feature::activate(ClientOnboardingEnabled::NAME);
        }
        $ben = new PortalClient(PortalFixtures::current());
        $ben->signIn($w['key'], Pl42WalkSeeder::BEN)->assertOk();
        app('auth')->forgetGuards();

        $out = [
            'agency' => $w['agency'], 'brand' => $w['brand'], 'wave' => $w['wave'], 'admin' => $w['admin'], 'manager' => $w['manager'], 'staff' => $w['staff'],
            'otherAdmin' => $w['otherAdmin'], 'key' => $w['key'], 'anna' => $w['anna'], 'ben' => $ben, 'store' => $store,
        ];
        if ($send) {
            self::send($out)->assertOk();
        }

        return $out;
    }

    /** @param array<string, mixed> $w */
    public static function url(array $w, string $suffix = ''): string
    {
        return "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/".ltrim($suffix, '/');
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function send(array $w, string $as = 'admin')
    {
        return StrategyFixtures::call($w[$as], 'POST', self::url($w, 'questionnaire/send'));
    }

    /**
     * @param  array<string, mixed>|null  $value
     * @return TestResponse<Response>
     */
    public static function answer(PortalClient $who, string $question, mixed $value, int $revision = 0)
    {
        return $who->post("questionnaire/questions/{$question}/answer", ['value' => $value, 'revision' => $revision]);
    }

    /** A valid value for any question that is not answered with files. @return array<string, mixed> */
    public static function valueFor(Question $q): array
    {
        return match ($q->kind) {
            'people' => ['rows' => [['name' => 'Pat Example', 'role' => 'Marketing', 'email' => 'pat@client.example.test']]],
            'single', 'multi' => ['choice' => [$q->options[0]]] + ($q->details === [] ? [] : ['detail' => $q->details[0]]),
            'number' => ['number' => 10],
            'text' => ['text' => 'Plain answer'],
            'link' => ['url' => 'https://example.test/a'],
            'rows' => ['rows' => [array_map(static fn (string $f): string => str_starts_with($f, 'url_') ? 'https://example.test/p' : 'Item', array_combine(array_keys($q->fields), array_keys($q->fields)))]],
            default => [],
        };
    }

    /**
     * A file through the REAL flow: start, the device's parts, complete. Returns the complete response.
     *
     * @return TestResponse<Response>
     */
    public static function upload(array $w, PortalClient $who, string $question, string $bytes, string $name = 'brand.pdf', ?string $mime = 'application/pdf')
    {
        $start = $who->post("questionnaire/questions/{$question}/files", ['name' => $name, 'bytes' => strlen($bytes), 'mime' => $mime])->assertOk();
        $upload = (string) $start->json('data.upload');
        $key = (string) BrandQuestionnaireUpload::query()->withoutGlobalScopes()->where('ulid', $upload)->value('object_key');
        $uploadId = (string) $w['store']->uploadIdFor($key);
        $w['store']->putPart($uploadId, 1, $bytes);

        return $who->post("questionnaire/uploads/{$upload}/complete");
    }

    /** Every required question answered (files through the real flow) by one person. @param array<string, mixed> $w */
    public static function fillRequired(array $w, PortalClient $who): void
    {
        foreach (QuestionnaireDefinition::questions() as $q) {
            if (! $q->required) {
                continue;
            }
            if ($q->kind === 'file') {
                self::upload($w, $who, $q->key, self::PDF)->assertOk();

                continue;
            }
            $r = self::answer($who, $q->key, self::valueFor($q));
            if ($r->status() !== 200) {
                throw new \RuntimeException("fillRequired: {$q->key} answered {$r->status()} ".(string) $r->json('errors.0.code'));
            }
            if ($q->takesFiles()) {
                self::upload($w, $who, $q->key, self::PDF)->assertOk();
            }
        }
    }
}
