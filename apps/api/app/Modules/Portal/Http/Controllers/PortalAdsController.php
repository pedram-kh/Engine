<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Services\ClientAdConversation;
use App\Modules\Editing\Services\ClientAdDrafts;
use App\Modules\Editing\Services\ClientAdLibrary;
use App\Modules\Editing\Services\ClientAdMedia;
use App\Modules\Editing\Services\ClientAdPortalReader;
use App\Modules\Editing\Services\ClientAdReplies;
use App\Modules\Editing\Services\ClientAdSubmit;
use App\Modules\Editing\Services\ClientAdWall;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * PL-8 (plan §4.2, §5): the ads the agency sent to the person's brand. The order on every route: `client_ad_review_enabled` and everything
 * it needs (off: the portal's ONE fixed 404, before any id is read); then every id through {@see ClientAdWall} (foreign, withdrawn,
 * missing and malformed are the same fixed 404, byte for byte); then the body. Nothing here is cached (`no-store`). Play answers a
 * short signed link of the item's SENT version (RQ12): it lives only in this answer and is never logged or stored.
 *
 * Stage 1 Part 1: reads, play, the client conversation and draft decisions. Stage 1 Part 2: Submit, download and the library.
 */
final class PortalAdsController
{
    public function __construct(
        private readonly ClientAdPortalReader $reader,
        private readonly ClientAdConversation $conversation,
        private readonly ClientAdDrafts $drafts,
        private readonly ClientAdSubmit $submitter,
        private readonly ClientAdLibrary $library,
    ) {}

    public function batches(Request $request): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $p): array => $this->reader->batches($p));
    }

    public function batch(Request $request, string $batch): JsonResponse
    {
        return $this->onBatch($request, $batch, fn (ClientPerson $p, ClientAdBatch $b): array => $this->reader->overview($p, $b));
    }

    public function creator(Request $request, string $batch, string $creator): JsonResponse
    {
        return $this->onBatch($request, $batch, fn (ClientPerson $p, ClientAdBatch $b): ?array => $this->reader->folder($p, $b, $creator));
    }

    public function item(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, fn (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i): array => $this->reader->item($p, $b, $i));
    }

    public function play(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, fn (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i): array => ClientAdMedia::play($i));
    }

    public function comments(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, fn (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i): array => $this->conversation->list($p, $b, $i));
    }

    /** Staging walk C14: this person has the ad's conversation open; `reply` is the newest agency reply they were shown. */
    public function repliesRead(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, function (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i) use ($request): array|JsonResponse {
            $in = $this->validate($request, ['reply' => ['required', 'string', 'size:26']]);

            return $in instanceof JsonResponse ? $in : ClientAdReplies::read($p, $i, (string) $in['reply']);
        });
    }

    public function addComment(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, function (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i) use ($request): array|JsonResponse {
            $in = $this->validate($request, [
                'request_id' => ['required', 'string', 'min:8', 'max:64'],
                'at_ms' => ['required', 'integer'],
                'body' => ['required', 'string', 'max:20000'],
                'drawing' => ['nullable'],
            ]);
            if ($in instanceof JsonResponse) {
                return $in;
            }

            return $this->conversation->post($p, $i, (int) $in['at_ms'], (string) $in['body'], $in['drawing'] ?? null, (string) $in['request_id']);
        }, 201);
    }

    public function reply(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $p) use ($request, $comment): array|JsonResponse {
            $in = $this->validate($request, ['request_id' => ['required', 'string', 'min:8', 'max:64'], 'body' => ['required', 'string', 'max:20000']]);

            return $in instanceof JsonResponse ? $in : $this->conversation->reply($p, $comment, (string) $in['body'], (string) $in['request_id']);
        }, 201);
    }

    public function editComment(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $p) use ($request, $comment): array|JsonResponse {
            $in = $this->validate($request, ['body' => ['required', 'string', 'max:20000'], 'drawing' => ['nullable']]);

            return $in instanceof JsonResponse ? $in : $this->conversation->edit($p, $comment, (string) $in['body'], $in['drawing'] ?? null);
        });
    }

    public function deleteComment(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $p) use ($comment): array {
            $this->conversation->delete($p, $comment);

            return ['deleted' => true];
        });
    }

    public function decide(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, function (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i) use ($request): array|JsonResponse {
            $in = $this->validate($request, ['decision' => ['required', 'string', 'max:20'], 'revision' => ['required', 'integer', 'min:0']]);
            if ($in instanceof JsonResponse) {
                return $in;
            }
            // The brand's own note (the portal gate G3 keeps internal field names out of this file); its length is checked by the service.
            $note = $request->input('note');
            if ($note !== null && ! is_string($note)) {
                return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => ['note']], headers: ['Cache-Control' => PortalResponse::NO_STORE]);
            }

            return $this->drafts->decide($p, $i, (string) $in['decision'], $note, (int) $in['revision']);
        });
    }

    public function submit(Request $request, string $batch): JsonResponse
    {
        return $this->onBatch($request, $batch, function (ClientPerson $p, ClientAdBatch $b) use ($request): array|JsonResponse {
            $in = $this->validate($request, ['request_id' => ['required', 'string', 'min:8', 'max:64'], 'send_number' => ['required', 'integer', 'min:1']]);

            return $in instanceof JsonResponse ? $in : $this->submitter->submit($p, $b, (int) $in['send_number'], (string) $in['request_id']);
        });
    }

    public function download(Request $request, string $item): JsonResponse
    {
        return $this->onItem($request, $item, fn (ClientPerson $p, ClientAdBatch $b, ClientAdBatchItem $i): array => $this->library->downloadItem($p, $b, $i));
    }

    public function library(Request $request): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $p): array => $this->library->forPerson($p));
    }

    public function libraryPlay(Request $request, string $item): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $p): array => $this->library->playForPerson($p, $item));
    }

    public function libraryDownload(Request $request, string $item): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $p): array => $this->library->downloadForPerson($p, $item));
    }

    /** @param  callable(ClientPerson, ClientAdBatch): (array<string, mixed>|JsonResponse|null)  $act */
    private function onBatch(Request $request, string $batch, callable $act): JsonResponse
    {
        return $this->run($request, function (ClientPerson $p) use ($batch, $act): array|JsonResponse|null {
            $b = ClientAdWall::batch($p, $batch);

            return $b === null ? null : $act($p, $b);
        });
    }

    /** @param  callable(ClientPerson, ClientAdBatch, ClientAdBatchItem): (array<string, mixed>|JsonResponse|null)  $act */
    private function onItem(Request $request, string $item, callable $act, int $status = 200): JsonResponse
    {
        return $this->run($request, function (ClientPerson $p) use ($item, $act): array|JsonResponse|null {
            $found = ClientAdWall::item($p, $item);

            return $found === null ? null : $act($p, $found['batch'], $found['item']);
        }, $status);
    }

    /** @param  callable(ClientPerson): (array<string, mixed>|JsonResponse|null)  $act */
    private function run(Request $request, callable $act, int $status = 200): JsonResponse
    {
        if (! ClientAdReviewEnabled::active()) {
            return PortalResponse::notFound();
        }
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }
        try {
            $out = $act($person);
        } catch (EditingRefused $e) {
            return $e->status === 404
                ? PortalResponse::notFound()
                : ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta, headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }
        if ($out instanceof JsonResponse) {
            return $out;
        }

        return $out === null ? PortalResponse::notFound() : new JsonResponse(['data' => $out], $status, ['Cache-Control' => PortalResponse::NO_STORE]);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>|JsonResponse
     */
    private function validate(Request $request, array $rules): array|JsonResponse
    {
        $v = Validator::make($request->all(), $rules);
        if ($v->fails()) {
            return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())], headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }

        return $v->validated();
    }
}
