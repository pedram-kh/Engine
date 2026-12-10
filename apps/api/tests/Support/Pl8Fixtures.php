<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Services\EditingCommentScope;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;

/**
 * PL-8 Stage 1 Part 1: a PL-7.3 world whose job is AGENCY-APPROVED (every ad approved on its first version), every flag on (the six of
 * PL-7 and `client_ad_review_enabled`), and two people of the brand with portal access: Zelda Quill and Ben Ford. The editor is renamed
 * Yorick Vane (the name canary of plan §3.4). The calls the agency's browser and the portal make.
 *
 * TEST FACTORIES ONLY (named so): {@see testOnlySubmission()}, {@see testOnlyNewVersion()}, {@see testOnlyComment()} write rows that PL-8
 * Part 2 (Submit, Send to editor, a new upload after client feedback) will write through the product. They are never a decision.
 */
final class Pl8Fixtures
{
    public const string ZELDA = 'zelda@client.example.test';

    public const string BEN = 'ben@client.example.test';

    public static function allFlags(): void
    {
        F::allFlags();
        Feature::activate(ClientAdReviewEnabled::NAME);
    }

    /** @return array<string, mixed> */
    public static function approved(): array
    {
        $w = Pl73Fixtures::inReview();
        Pl73Fixtures::approveAll($w);
        config(['queue.default' => 'null', 'mail.default' => 'array']);
        self::allFlags();
        $w['editor']->forceFill(['name' => 'Yorick Vane'])->save();

        return $w + [
            'zelda' => PortalFixtures::person($w['brand'], 'Zelda Quill', self::ZELDA, 'active'),
            'ben' => PortalFixtures::person($w['brand'], 'Ben Ford', self::BEN, 'active'),
            'key' => (string) app(BrandPortalAddress::class)->ensure($w['brand'])->public_key,
        ];
    }

    /**
     * A second brand of the same agency and a brand of another agency, each with one person and a portal key.
     *
     * @return array{brandB: Brand, otto: ClientPerson, keyB: string, otherBrand: Brand, olga: ClientPerson, keyOther: string}
     */
    public static function strangers(array $w): array
    {
        $brandB = Brand::factory()->forAgency($w['agency']->id)->createOne(['name' => 'Second Brand']);
        $otherAgency = Agency::factory()->createOne(['name' => 'Other Agency']);
        $otherBrand = Brand::factory()->forAgency($otherAgency->id)->createOne(['name' => 'Far Brand']);

        return [
            'brandB' => $brandB,
            'otto' => PortalFixtures::person($brandB, 'Otto Brandb', 'otto@second.example.test', 'active'),
            'keyB' => (string) app(BrandPortalAddress::class)->ensure($brandB)->public_key,
            'otherBrand' => $otherBrand,
            'olga' => PortalFixtures::person($otherBrand, 'Olga Faraway', 'olga@far.example.test', 'active'),
            'keyOther' => (string) app(BrandPortalAddress::class)->ensure($otherBrand)->public_key,
        ];
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  list<string>|null  $jobs
     * @return TestResponse<Response>
     */
    public static function send(array $w, string $name = 'Spring ads', ?array $jobs = null, bool $downloads = true, ?User $as = null, ?string $note = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->postJson(F::url($w, "/waves/{$w['wave']->ulid}/client-batches"), [
            'name' => $name, 'jobs' => $jobs ?? [$w['job']->ulid], 'downloads_enabled' => $downloads, 'note' => $note,
        ]);
    }

    /** @param  array<string, mixed>  $w */
    public static function batchUrl(array $w, string $batch, string $suffix = ''): string
    {
        return F::url($w, "/client-batches/{$batch}".$suffix);
    }

    /** @param  array<string, mixed>  $w */
    public static function client(array $w, string $email = self::ZELDA, ?string $key = null): PortalClient
    {
        self::allFlags();
        app('auth')->forgetGuards();
        // The agency calls before this leave the test process's tenant set; a real portal request starts with none.
        app(TenancyContext::class)->forget();
        $c = new PortalClient(PortalFixtures::current());
        $c->signIn($key ?? (string) $w['key'], $email)->assertOk();
        app('auth')->forgetGuards();

        return $c;
    }

    public static function batch(string $ulid): ClientAdBatch
    {
        return ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
    }

    /** @return list<ClientAdBatchItem> the live items of a batch, in order */
    public static function items(string $batchUlid): array
    {
        return array_values(ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', self::batch($batchUlid)->id)->whereNull('superseded_at')->orderBy('id')->get()->all());
    }

    /**
     * A JSON list from a response, as a typed collection of rows.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(mixed $list): Collection
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = is_array($list) ? array_values(array_filter($list, 'is_array')) : [];

        return new Collection($rows);
    }

    /**
     * The one row of a JSON list whose `$key` is `$value`; fails the test when there is none.
     *
     * @return array<string, mixed>
     */
    public static function row(mixed $list, string $key, mixed $value): array
    {
        $row = self::rows($list)->firstWhere($key, $value);
        if (! is_array($row)) {
            throw new \RuntimeException("No row with {$key} = ".json_encode($value));
        }

        return $row;
    }

    /** @return list<ClientAdBatchItem> the items of the batch's CURRENT sending (live, send number = the batch's send count), in order */
    public static function current(string $batchUlid): array
    {
        $b = self::batch($batchUlid);

        return array_values(ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $b->id)->whereNull('superseded_at')
            ->where('send_number', $b->send_count)->orderBy('id')->get()->all());
    }

    /**
     * PL-8 Part 2: the portal sets a draft on every item of the current sending (the real route). `$changes` lists item positions
     * (0-based) that ask for changes, with a note; the rest approve.
     *
     * @param  list<int>  $changes
     */
    public static function decideAll(PortalClient $c, string $batchUlid, array $changes = [], string $note = 'Shorter intro.'): void
    {
        foreach (self::current($batchUlid) as $i => $item) {
            $rev = (int) ($c->get("ads/items/{$item->ulid}")->assertOk()->json('data.draft.revision') ?? 0);
            $body = in_array($i, $changes, true) ? ['decision' => 'changes_requested', 'note' => $note] : ['decision' => 'approved'];
            $c->post("ads/items/{$item->ulid}/decision", $body + ['revision' => $rev])->assertOk();
        }
    }

    /** @return TestResponse<Response> the portal's Submit of the batch's current sending (the real route) */
    public static function submit(PortalClient $c, string $batchUlid, ?int $sendNumber = null, ?string $requestId = null): TestResponse
    {
        return $c->post("ads/batches/{$batchUlid}/submit", [
            'send_number' => $sendNumber ?? self::batch($batchUlid)->send_count, 'request_id' => $requestId ?? (string) Str::uuid(),
        ]);
    }

    /**
     * PL-8 Part 2: the agency's Send to editor of a submission (the real route).
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, string>  $notes
     * @return TestResponse<Response>
     */
    public static function sendToEditor(array $w, string $submission, array $notes = [], ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->postJson(F::url($w, "/client-submissions/{$submission}/send-to-editor"), ['notes' => $notes]);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function sendAgain(array $w, string $batch, ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->postJson(self::batchUrl($w, $batch, '/send-again'));
    }

    /** TEST FACTORY ONLY (Submit is PL-8 Part 2): a submission row for the batch's current sending. Writes no decision. */
    public static function testOnlySubmission(string $batchUlid, ?ClientPerson $person = null): ClientAdSubmission
    {
        $b = self::batch($batchUlid);

        return ClientAdSubmission::query()->create([
            'agency_id' => $b->agency_id, 'batch_id' => $b->id, 'send_number' => $b->send_count, 'client_person_id' => $person?->id, 'submitted_at' => now(),
        ]);
    }

    /**
     * TEST FACTORY ONLY: a newer UPLOADED version of the item's ad, made the ad's current one (as a PL-8 Part 2 round would), with its own
     * object key and thumbnail key. Returns the version.
     */
    public static function testOnlyNewVersion(ClientAdBatchItem $item, string $marker = 'v-new'): EditingAdVersion
    {
        $old = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->firstOrFail();
        $new = $old->replicate(['ulid']);
        $new->forceFill([
            'ulid' => (string) Str::ulid(), 'number' => (int) $old->number + 1, 'object_key' => "editing/test-only/{$marker}.mp4",
            'thumb_object_key' => "editing/test-only/{$marker}.jpg", 'thumb_status' => EditingAdVersion::THUMB_READY,
        ])->save();
        EditingAd::query()->withoutGlobalScopes()->whereKey($item->ad_id)->update(['current_version_id' => $new->id]);

        return $new;
    }

    /**
     * TEST FACTORY ONLY: a comment row written straight through the one write door, for the viewer rules (a forwarded client comment,
     * an agency reply in the client conversation, a submitted client comment) that PL-8 Part 2 writes through the product.
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function testOnlyComment(ClientAdBatchItem $item, array $attrs): EditingComment
    {
        return EditingCommentScope::insert($attrs + [
            'agency_id' => $item->agency_id, 'job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $item->ad_version_id,
            'at_ms' => 1000, 'request_id' => (string) Str::uuid(), 'batch_item_id' => $item->id, 'audience' => EditingComment::CLIENT,
        ]);
    }
}
