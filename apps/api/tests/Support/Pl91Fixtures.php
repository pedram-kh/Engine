<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Ai\Enums\AiLimitScope;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Jobs\WriteAiDrafts;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Providers\Fake\FakeAiProvider;
use App\Modules\Ai\Services\AiWriter;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveUsp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Assert;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** PL-9.1 — the strategy world with the AI flag on, limits that leave room, a questionnaire, and the pretend provider. All text is invented. */
final class Pl91Fixtures
{
    /** 100 USD, in millionths of a dollar. */
    public const MUCH = 100_000_000;

    /** @return array<string, mixed> */
    public static function world(bool $limits = true): array
    {
        $w = StrategyFixtures::world();
        Feature::activate(AiEnabled::NAME);
        $w['brand']->update(['name' => 'Example Soap', 'description' => 'An invented soap for sensitive hands.', 'industry' => 'beauty']);
        if ($limits) {
            self::limits();
        }

        return $w;
    }

    public static function limits(?int $platform = self::MUCH, ?int $agency = self::MUCH, ?int $run = self::MUCH): void
    {
        foreach (['platform' => $platform, 'agency_default' => $agency, 'run' => $run] as $scope => $micros) {
            AiLimit::query()->where('scope', $scope)->delete();
            if ($micros !== null) {
                AiLimit::query()->create(['scope' => AiLimitScope::from($scope), 'amount_micros' => $micros]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $answers  question key => stored value
     */
    public static function answers(array $w, array $answers): BrandQuestionnaire
    {
        $q = BrandQuestionnaire::query()->withoutGlobalScopes()->firstOrCreate(
            ['brand_id' => $w['brand']->id],
            ['agency_id' => $w['agency']->id, 'definition_version' => 1, 'sent_at' => now()],
        );
        foreach ($answers as $key => $value) {
            BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->updateOrCreate(
                ['questionnaire_id' => $q->id, 'question_key' => $key],
                ['agency_id' => $w['agency']->id, 'value' => $value, 'revision' => 1, 'answered_at' => now()],
            );
        }

        return $q;
    }

    public static function fake(): FakeAiProvider
    {
        $provider = app(AiProvider::class);

        return $provider instanceof FakeAiProvider ? $provider : throw new RuntimeException('The tests must run with the pretend provider.');
    }

    /** @param  array<string, mixed>  $w */
    public static function url(array $w, string $suffix = ''): string
    {
        return WaveFixtures::wavesUrl($w['agency'], $w['brand'], $w['wave']->ulid.'/ai'.($suffix === '' ? '' : '/'.$suffix));
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function call(array $w, string $method, string $suffix = '', array $body = [], ?User $as = null): TestResponse
    {
        return StrategyFixtures::call($as ?? $w['staff'], $method, self::url($w, $suffix), $body);
    }

    /**
     * Asks and runs the job, as the worker would.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $body
     */
    public static function ask(array $w, string $suffix = 'usps', array $body = [], ?User $as = null): AiRun
    {
        $ulid = (string) self::call($w, 'POST', $suffix, $body, $as)->assertStatus(202)->json('data.run.id');

        return self::work(AiRun::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail());
    }

    public static function work(AiRun $run): AiRun
    {
        app()->forgetInstance(AiWriter::class);
        // The queued job itself, as the worker runs it: it also carries what the person who asked said (PL-9.2).
        $queue = Queue::getFacadeRoot();
        $job = $queue instanceof QueueFake ? $queue->pushed(WriteAiDrafts::class, static fn (WriteAiDrafts $j): bool => $j->runId === $run->id)->first() : self::stored($run);
        ($job ?? new WriteAiDrafts($run->id))->handle(app(AiWriter::class));

        return AiRun::query()->withoutGlobalScopes()->findOrFail($run->id);
    }

    /** A run that is going, made without asking. @param array<string, mixed> $w @param array<string, mixed> $more */
    public static function going(array $w, array $more = []): AiRun
    {
        return AiRun::query()->create($more + [
            'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'kind' => 'usps', 'state' => AiRunState::Asked,
            'asked_by_user_id' => $w['staff']->id, 'asked_at' => now(), 'provider' => 'fake', 'model' => 'sample-texts', 'instructions_version' => 1,
        ]);
    }

    /** None of these words is in the text: one check per word, each named when it fails. */
    public static function lacks(string $text, string ...$words): void
    {
        Assert::assertNotSame('', $text, 'There is no text to look in.');
        foreach ($words as $word) {
            Assert::assertStringNotContainsString($word, $text);
        }
    }

    /** @return list<string> the ulids of the drafts that wait, in order */
    public static function waiting(): array
    {
        return array_values(AiDraft::query()->withoutGlobalScopes()->where('state', 'proposed')->orderBy('position')->get()->map(static fn (AiDraft $d): string => $d->ulid)->all());
    }

    /** @param array<string, mixed> $w */
    public static function share(array $w, string $section, ?string $market = null): void
    {
        PortalFixtures::armed();
        SharingFixtures::section($w, $section, $market)->assertSuccessful();
    }

    /** The client approved a section. @param array<string, mixed> $w */
    public static function approve(array $w, string $section, ?int $marketId = null): void
    {
        // Only a section that is shared and has something in it can be answered.
        if ($section === 'usps' && WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->doesntExist()) {
            ConceptFixtures::usp($w);
        }
        $code = $marketId === null ? null : array_search($marketId, $w['mkid'], true);
        $market = $code === null ? null : $w['mk'][$code];
        self::share($w, $section, $market);
        StrategyFixtures::call($w['manager'], 'POST', StrategyFixtures::u($w, "sections/{$section}/client-answer"), array_filter([
            'status' => 'approved', 'reason' => 'Said so by phone.', 'market' => $market,
        ]))->assertSuccessful();
        if (WaveClientAnswer::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->where('section_key', $section)->value('status') !== 'approved') {
            throw new RuntimeException('The section was not approved.');
        }
    }

    /** @param array<string, mixed> $w */
    public static function pdf(array $w, string $bytes = "%PDF-1.7\nAn invented brochure.\n%%EOF", string $mime = 'application/pdf', ?int $size = null): BrandFile
    {
        Storage::fake('media');
        $file = BrandFile::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'mime_type' => $mime, 'size_bytes' => $size ?? strlen($bytes)]);
        Storage::disk('media')->put($file->storage_key, $bytes);

        return $file;
    }

    /** @param list<array<string, mixed>> $usps */
    public static function uspAnswer(array $usps): string
    {
        return (string) json_encode(['usps' => array_map(static fn (array $u): array => $u + ['title' => 'A title', 'explainer' => 'An explainer.', 'creative_angle' => 'An angle.', 'copy_seed' => 'A line.'], $usps)]);
    }

    /** @param list<array<string, mixed>> $cells */
    public static function cellAnswer(array $cells): string
    {
        return (string) json_encode(['cells' => array_map(static fn (array $c): array => $c + ['persona' => 'P1', 'usp' => 'U1', 'level' => 'priority', 'message_line' => 'A line.', 'rationale' => 'A reason.'], $cells)]);
    }

    /** The job of this run as it stands in the table `jobs`, decrypted as a worker would. */
    private static function stored(AiRun $run): ?WriteAiDrafts
    {
        foreach (DB::table('jobs')->where('queue', 'ai')->pluck('payload') as $payload) {
            $job = unserialize(Crypt::decrypt((string) data_get(json_decode((string) $payload, true), 'data.command')));
            if ($job instanceof WriteAiDrafts && $job->runId === $run->id) {
                return $job;
            }
        }

        return null;
    }
}
