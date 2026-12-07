<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Core\Storage\ByteSniffer;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Enums\BrandFileType;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Brands\Services\BrandFileUploadService;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Questionnaire\ClientFileLimits;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireFiles;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PL-6X.2 Files (ruling 1, 3 and 13 of 2026-12-06): the files the brand's OWN client people sent, shown to the brand's people; one more way to
 * send one (straight to the object store in parts, up to 300 MB, the same types and byte checks as the questionnaire's Client files).
 *
 * What a client person sees is the "visible set": a live Client file of THEIR brand that has a row in `brand_client_files` (sent from the Files
 * page) or in `brand_questionnaire_files` (sent through the questionnaire). A file the agency uploaded is in neither and is never shown. The
 * uploader's name comes from the file's own column; when that person was deleted the file stays and the uploader reads "a former client contact"
 * (the file belongs to the brand, ruling 13).
 *
 * Every write re-reads the person under a shared lock after taking the brand row lock (the order the agency's add and remove use), so a person
 * removed a moment ago can neither start, finish, remove nor download. The caps (files and bytes per brand, open uploads per person) are
 * counted under the brand lock at the start. A signed link is returned to the caller and is never logged, audited or kept. Audit payloads: ulids.
 */
final class ClientFiles
{
    public function __construct(
        private readonly FootageStorage $storage,
        private readonly QuestionnaireService $questionnaires,
        private readonly FileRequestService $requests,
    ) {}

    /**
     * The files a client person may see, newest first.
     *
     * @return Collection<int, BrandFile>
     */
    public function list(ClientPerson $person): Collection
    {
        return $this->visible($person->brand_id)->with('uploadedByClientPerson')->orderByDesc('id')->get();
    }

    /** @return Builder<BrandFile> */
    public function visible(int $brandId): Builder
    {
        return BrandFile::query()->withoutGlobalScopes()->where('brand_id', $brandId)->whereNull('deleted_at')
            ->where(static function (Builder $q) use ($brandId): void {
                $q->whereIn('id', DB::table('brand_client_files')->select('brand_file_id')->where('brand_id', $brandId))
                    ->orWhereIn('id', DB::table('brand_questionnaire_files')->select('brand_file_id')
                        ->whereIn('questionnaire_id', DB::table('brand_questionnaires')->select('id')->where('brand_id', $brandId)));
            });
    }

    /**
     * What the portal shows of one file: ulid, name, size, type word, who sent it (name, or null for a former contact), date. No key, no link.
     *
     * @return array<string, mixed>
     */
    public function present(BrandFile $file, ClientPerson $viewer): array
    {
        $by = $file->uploadedByClientPerson;
        /** @var object{id: int, note: string|null}|null $mark */
        $mark = DB::table('brand_client_files')->where('brand_file_id', $file->id)->first(['id', 'note']);
        $sentFromFiles = $mark !== null;

        return [
            'id' => $file->ulid,
            'name' => $file->original_filename,
            'size_bytes' => (int) $file->size_bytes,
            'type' => $file->file_type->value,
            'uploaded_by' => $by === null ? null : $by->getAttributeValue('name'),
            'former_contact' => $by === null,
            'you' => $by !== null && $by->id === $viewer->id,
            'can_remove' => $sentFromFiles && $by !== null && $by->id === $viewer->id,
            // The note the sender typed for the agency (A3): shown to the brand's own people only, never in a mail, a bell text, an audit row or a log.
            'note' => $mark?->note,
            'added_at' => $file->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array{upload: string, part_bytes: int, part_count: int, max_bytes: int}
     *
     * @throws QuestionnaireRefused
     */
    public function start(ClientPerson $person, string $filename, int $bytes, ?string $mime, ?string $requestUlid = null): array
    {
        if ($bytes < 1) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_EMPTY, 'That file is empty.');
        }
        if ($bytes > ClientFileLimits::MAX_BYTES) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_TOO_LARGE, 'That file is over 300 MB.');
        }
        $name = QuestionnaireFiles::cleanName($filename);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $type = ClientFileLimits::TYPES[$ext] ?? null;
        $declared = strtolower(trim((string) $mime));
        if ($type === null || (! in_array($declared, ClientFileLimits::BLANK_MIME, true) && ! in_array($declared, $type[2], true))) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_TYPE_NOT_ALLOWED, 'That kind of file is not accepted.');
        }

        return DB::transaction(function () use ($person, $name, $ext, $type, $declared, $bytes, $requestUlid): array {
            $brand = $this->lockedBrand($person);
            $this->questionnaires->livePerson($person);
            $this->assertCaps($person, $brand, $bytes);
            $requestId = null;
            if ($requestUlid !== null) {
                // A request of THIS brand (anything else is the fixed 404) that is still open (else `request_closed`).
                $request = FileRequest::query()->withoutGlobalScopes()->where('ulid', $requestUlid)->where('brand_id', $brand->id)->first() ?? throw QuestionnaireRefused::notFound();
                if (! FileRequestService::acceptsFiles($request)) {
                    throw new QuestionnaireRefused(422, 'request_closed', 'That request is no longer open.');
                }
                $requestId = $request->id;
            }

            $agency = $brand->agency;
            $key = BrandFileUploadService::prefix($agency, $brand).Str::ulid().'.'.$ext;
            try {
                $uploadId = $this->storage->createMultipart($key, $type[1]);
            } catch (FootageStorageFailed) {
                throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The upload could not start right now. Try again in a moment.');
            }
            $row = ClientFileUpload::query()->create([
                'agency_id' => $brand->agency_id,
                'brand_id' => $brand->id,
                'client_person_id' => $person->id,
                'file_request_id' => $requestId,
                'status' => ClientFileUpload::UPLOADING,
                'kind' => $type[0],
                'declared_mime' => $declared === '' ? null : $declared,
                'original_filename' => $name,
                'object_key' => $key,
                's3_upload_id' => $uploadId,
                'part_size' => FootageLimits::PART_BYTES,
                'declared_bytes' => $bytes,
                'started_at' => Carbon::now(),
                'last_activity_at' => Carbon::now(),
                'expires_at' => Carbon::now()->addDays(ClientFileLimits::IDLE_DAYS),
            ]);

            return ['upload' => $row->ulid, 'part_bytes' => FootageLimits::PART_BYTES, 'part_count' => FootageLimits::partCount($bytes), 'max_bytes' => ClientFileLimits::MAX_BYTES];
        });
    }

    /**
     * @param  list<int>  $numbers
     * @return array{parts: list<array{number: int, url: string, bytes: int}>, expires_in: int}
     */
    public function signParts(ClientPerson $person, string $uploadUlid, array $numbers): array
    {
        $this->questionnaires->livePerson($person);
        $up = $this->own($person, $uploadUlid);
        if ($up->status !== ClientFileUpload::UPLOADING || $up->s3_upload_id === null) {
            throw new QuestionnaireRefused(409, 'upload_not_open', 'That upload is not open any more.');
        }
        if ($up->expires_at->isPast()) {
            throw new QuestionnaireRefused(410, 'upload_expired', 'That upload expired. Start it again.');
        }
        $numbers = array_values(array_unique($numbers));
        $count = FootageLimits::partCount($up->declared_bytes);
        if ($numbers === [] || count($numbers) > FootageLimits::SIGN_BATCH) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'Ask for between 1 and '.FootageLimits::SIGN_BATCH.' parts at a time.');
        }
        $out = [];
        try {
            foreach ($numbers as $n) {
                if ($n < 1 || $n > $count) {
                    throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'There is no such part.');
                }
                $len = FootageLimits::partLength($up->declared_bytes, $n);
                $out[] = ['number' => $n, 'bytes' => $len, 'url' => $this->storage->presignPart($up->object_key, $up->s3_upload_id, $n, $len, ClientFileLimits::PART_URL_MINUTES)];
            }
        } catch (FootageStorageFailed) {
            throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The upload could not continue right now. Try again in a moment.');
        }
        ClientFileUpload::query()->withoutGlobalScopes()->whereKey($up->id)->where('status', ClientFileUpload::UPLOADING)
            ->update(['last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(ClientFileLimits::IDLE_DAYS)]);

        return ['parts' => $out, 'expires_in' => ClientFileLimits::PART_URL_MINUTES * 60];
    }

    /** @return array{upload: string, status: string, parts: list<int>} */
    public function resume(ClientPerson $person, string $uploadUlid): array
    {
        $this->questionnaires->livePerson($person);
        $up = $this->own($person, $uploadUlid);
        $parts = [];
        if ($up->status === ClientFileUpload::UPLOADING && $up->s3_upload_id !== null) {
            try {
                $parts = array_keys($this->storage->listParts($up->object_key, $up->s3_upload_id) ?? []);
            } catch (FootageStorageFailed) {
                throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.');
            }
        }

        return ['upload' => $up->ulid, 'status' => $up->status, 'parts' => $parts];
    }

    /**
     * Finish the upload: assemble, check size and BYTES, then make it a Client file of the brand, marked as sent by its people. Safe to repeat.
     *
     * @return array{file: array<string, mixed>, request_closed?: bool, fulfilled_request?: string|null}
     */
    public function complete(ClientPerson $person, string $uploadUlid, ?string $note = null): array
    {
        $note = self::cleanNote($note);
        $up = DB::transaction(function () use ($person, $uploadUlid): ?ClientFileUpload {
            $this->questionnaires->livePerson($person);
            $this->own($person, $uploadUlid);
            $row = ClientFileUpload::query()->where('ulid', $uploadUlid)->lockForUpdate()->firstOrFail();
            if ($row->status === ClientFileUpload::DONE) {
                return null;
            }
            if ($row->status === ClientFileUpload::COMPLETING && $row->last_activity_at->greaterThan(Carbon::now()->subSeconds(ClientFileLimits::STUCK_SECONDS))) {
                throw new QuestionnaireRefused(409, 'upload_completing', 'That upload is being finished.');
            }
            if (! in_array($row->status, [ClientFileUpload::UPLOADING, ClientFileUpload::COMPLETING], true)) {
                throw new QuestionnaireRefused(409, 'upload_not_open', 'That upload is not open any more.');
            }
            if ($row->expires_at->isPast()) {
                throw new QuestionnaireRefused(410, 'upload_expired', 'That upload expired. Start it again.');
            }
            $row->forceFill(['status' => ClientFileUpload::COMPLETING, 'last_activity_at' => Carbon::now()])->save();

            return $row;
        });
        if ($up === null) {
            return ['file' => $this->fileOfUpload($person, $uploadUlid)];
        }

        $size = $this->verify($up);

        $done = DB::transaction(function () use ($person, $up, $size, $note): ?array {
            $brand = $this->lockedBrand($person);
            try {
                $this->questionnaires->livePerson($person);
            } catch (QuestionnaireRefused) {
                return null;   // removed while the file was being finished: nothing of it is kept (discarded below, OUTSIDE this transaction so the closed row is saved)
            }
            $fresh = ClientFileUpload::query()->whereKey($up->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === ClientFileUpload::DONE) {
                return ['file' => $this->fileOfUpload($person, $fresh->ulid)];
            }
            $type = ClientFileLimits::TYPES[strtolower(pathinfo($fresh->object_key, PATHINFO_EXTENSION))] ?? null;
            if ($type === null) {
                throw QuestionnaireRefused::notFound();
            }
            $file = BrandFile::query()->create([
                'agency_id' => $brand->agency_id,
                'brand_id' => $brand->id,
                'original_filename' => $fresh->original_filename,
                'storage_key' => $fresh->object_key,
                'mime_type' => $type[1],
                'size_bytes' => $size,
                'file_type' => BrandFileType::Other,
                'uploaded_by_user_id' => null,
                'uploaded_by_client_person_id' => $person->id,
            ]);
            $mark = BrandClientFile::query()->create([
                'agency_id' => $brand->agency_id,
                'brand_id' => $brand->id,
                'brand_file_id' => $file->id,
                'uploaded_by_client_person_id' => $person->id,
                'note' => $note,
            ]);
            // The request this upload was started for (request row locked): open, this FIRST file fulfils it; already fulfilled, the file is one more
            // for it (no second fulfilment); withdrawn, the file is kept unlinked.
            $answered = null;
            $first = false;
            if ($fresh->file_request_id !== null) {
                $result = $this->requests->answer($fresh->file_request_id, $brand->id, $person, $file->ulid, $brand->ulid);
                if ($result !== null) {
                    $answered = $result['request'];
                    $first = $result['first'];
                    $mark->forceFill(['file_request_id' => $answered->id])->save();
                }
            }
            $fresh->forceFill(['status' => ClientFileUpload::DONE, 'last_activity_at' => Carbon::now(), 's3_upload_id' => null])->save();
            Audit::log(
                action: AuditAction::ClientFileAdded,
                actor: $person,
                actorType: 'client_person',
                subject: $file,
                agencyId: $brand->agency_id,
                metadata: ['file' => $file->ulid, 'brand' => $brand->ulid],
            );

            // The agency's bell, after commit: the FIRST file of a request tells "request fulfilled" (once); every other file (no request, a closed one,
            // or a later file of a fulfilled one) is told by the batched "a client added a file".
            $brandId = $brand->id;
            $fileUlid = $file->ulid;
            $answeredId = $first ? $answered?->id : null;
            DB::afterCommit(static fn () => $answeredId !== null
                ? app(ClientTeamFilesNotifier::class)->requestFulfilled($answeredId, $fileUlid)
                : app(ClientTeamFilesNotifier::class)->fileUploaded($brandId, $fileUlid));
            $out = ['file' => $this->present($file->loadMissing('uploadedByClientPerson'), $person)];
            if ($fresh->file_request_id !== null) {
                $out['request_closed'] = $answered === null;
                $out['fulfilled_request'] = $answered?->ulid;
            }

            return $out;
        });
        if ($done === null) {
            $this->discard($up);

            throw QuestionnaireRefused::notFound();
        }

        return $done;
    }

    /** Abandon an open upload. Nothing of it is kept. */
    public function abort(ClientPerson $person, string $uploadUlid): void
    {
        $up = DB::transaction(function () use ($person, $uploadUlid): ?ClientFileUpload {
            $this->questionnaires->livePerson($person);
            $this->own($person, $uploadUlid);
            $row = ClientFileUpload::query()->where('ulid', $uploadUlid)->lockForUpdate()->firstOrFail();
            if (! in_array($row->status, [ClientFileUpload::UPLOADING, ClientFileUpload::COMPLETING], true)) {
                return null;
            }
            $row->forceFill(['status' => ClientFileUpload::ABORTED])->save();

            return $row;
        });
        if ($up !== null) {
            $this->discard($up);
        }
    }

    /** The person who sent a file from the Files page removes it: the object first, then the Client file (the row is soft-deleted). */
    public function remove(ClientPerson $person, string $fileUlid): void
    {
        DB::transaction(function () use ($person, $fileUlid): void {
            $brand = $this->lockedBrand($person);
            $this->questionnaires->livePerson($person);
            $file = BrandFile::query()->withoutGlobalScopes()->where('ulid', $fileUlid)->where('brand_id', $person->brand_id)->whereNull('deleted_at')->first() ?? throw QuestionnaireRefused::notFound();
            $mark = BrandClientFile::query()->withoutGlobalScopes()->where('brand_file_id', $file->id)->first();
            if ($mark === null || $mark->uploaded_by_client_person_id !== $person->id) {
                throw QuestionnaireRefused::notFound();
            }
            try {
                $this->storage->delete($file->storage_key);
            } catch (FootageStorageFailed) {
                throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The file could not be removed right now. Try again in a moment.');
            }
            $file->delete();
            Audit::log(
                action: AuditAction::ClientFileRemoved,
                actor: $person,
                actorType: 'client_person',
                subject: $file,
                agencyId: $brand->agency_id,
                metadata: ['file' => $file->ulid, 'brand' => $brand->ulid],
            );
        });
    }

    /** A short-lived signed link to read one visible file, forced to download. Returned, never logged or kept. */
    public function download(ClientPerson $person, string $fileUlid): string
    {
        $this->questionnaires->livePerson($person);
        $file = $this->visible($person->brand_id)->where('ulid', $fileUlid)->first() ?? throw QuestionnaireRefused::notFound();
        try {
            return $this->storage->presignGet($file->storage_key, ClientFileLimits::DOWNLOAD_URL_MINUTES, 'attachment; filename="'.self::downloadName($file).'"', $file->mime_type);
        } catch (FootageStorageFailed) {
            throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The file could not be read right now. Try again in a moment.');
        }
    }

    /**
     * The note a client typed for the agency, as it is stored: plain text, control characters out (a line break stays), the ends trimmed;
     * empty becomes null. The length (500 characters) is checked by the caller on THIS result, so what is counted is what is kept.
     */
    public static function cleanNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }
        $note = (string) preg_replace(['/\r\n?/', '/[^\P{C}\n]+/u'], ["\n", ' '], $note);
        $note = trim($note);

        return $note === '' ? null : $note;
    }

    /** Close the upload row and delete what the store holds. A failed delete is left to the sweeper (the row is `aborted`). */
    public function discard(ClientFileUpload $up): void
    {
        $up->forceFill(['status' => ClientFileUpload::ABORTED])->save();
        try {
            if ($up->s3_upload_id !== null) {
                $this->storage->abort($up->object_key, $up->s3_upload_id);
            }
            $this->storage->delete($up->object_key);
            $up->forceFill(['s3_upload_id' => null])->save();
        } catch (FootageStorageFailed) {
            // the sweeper tries again
        }
    }

    /** Files, bytes and open uploads under the brand lock (the caller holds it). */
    private function assertCaps(ClientPerson $person, Brand $brand, int $newBytes): void
    {
        $open = ClientFileUpload::query()->withoutGlobalScopes()->where('brand_id', $brand->id)
            ->whereIn('status', [ClientFileUpload::UPLOADING, ClientFileUpload::COMPLETING])->where('expires_at', '>', Carbon::now());
        $mine = (clone $open)->where('client_person_id', $person->id)->count();
        if ($mine >= (int) config('portal.files.max_open_uploads')) {
            throw new QuestionnaireRefused(422, 'too_many_open_uploads', 'Finish or cancel an upload before you start another.');
        }
        $files = $this->visible($brand->id)->count();
        $bytes = (int) $this->visible($brand->id)->sum('size_bytes') + (int) (clone $open)->sum('declared_bytes');
        $openCount = (clone $open)->count();
        if ($files + $openCount >= (int) config('portal.files.max_per_brand') || $bytes + $newBytes > (int) config('portal.files.max_bytes_per_brand')) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_LIMIT_REACHED, 'This brand has reached the most files it can hold. Ask your agency.');
        }
    }

    /** Step B: assemble, then size and BYTES. A wrong type is deleted at once. */
    private function verify(ClientFileUpload $up): int
    {
        $key = $up->object_key;
        try {
            $parts = $up->s3_upload_id === null ? null : $this->storage->listParts($key, $up->s3_upload_id);
            if ($parts !== null) {
                $etags = [];
                for ($n = 1; $n <= FootageLimits::partCount($up->declared_bytes); $n++) {
                    if (! isset($parts[$n]) || $parts[$n]['size'] !== FootageLimits::partLength($up->declared_bytes, $n)) {
                        $up->forceFill(['status' => ClientFileUpload::UPLOADING])->save();
                        throw new QuestionnaireRefused(409, 'parts_missing', 'Some of the file has not arrived yet.');
                    }
                    $etags[$n] = $parts[$n]['etag'];
                }
                $this->storage->complete($key, (string) $up->s3_upload_id, $etags);
            }
            $size = $this->storage->size($key);
            if ($size === null) {
                $this->discard($up);
                throw new QuestionnaireRefused(410, 'upload_expired', 'That upload expired. Start it again.');
            }
            if ($size !== $up->declared_bytes || $size > ClientFileLimits::MAX_BYTES) {
                $this->discard($up);
                throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_TOO_LARGE, 'The file that arrived is not the size that was announced.');
            }
            if (! ByteSniffer::is($up->kind, $size, fn (int $start, int $length): string => $this->storage->readRange($key, $start, $length))) {
                $this->discard($up);
                throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_TYPE_NOT_ALLOWED, "That file isn't the kind of file its name says.");
            }
        } catch (FootageStorageFailed) {
            throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The file could not be finished right now. Try again in a minute.');
        }

        return $size;
    }

    /** The brand row, locked (the same lock the agency's add and remove take); an archived or missing brand is the fixed 404. */
    private function lockedBrand(ClientPerson $person): Brand
    {
        $brand = Brand::withTrashed()->whereKey($person->brand_id)->lockForUpdate()->first();
        if ($brand === null || $brand->trashed()) {
            throw QuestionnaireRefused::notFound();
        }

        return $brand;
    }

    /** An upload of THIS person in THIS brand; anything else is the same fixed 404. */
    private function own(ClientPerson $person, string $uploadUlid): ClientFileUpload
    {
        return ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $uploadUlid)->where('brand_id', $person->brand_id)->where('client_person_id', $person->id)->first()
            ?? throw QuestionnaireRefused::notFound();
    }

    /** @return array<string, mixed> */
    private function fileOfUpload(ClientPerson $person, string $uploadUlid): array
    {
        $up = ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $uploadUlid)->firstOrFail();
        $file = BrandFile::query()->withoutGlobalScopes()->where('storage_key', $up->object_key)->with('uploadedByClientPerson')->firstOrFail();

        return $this->present($file, $person);
    }

    private static function downloadName(BrandFile $file): string
    {
        $ext = pathinfo($file->storage_key, PATHINFO_EXTENSION);
        $base = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($file->original_filename, PATHINFO_FILENAME));
        $base = trim($base, '-') ?: 'file-'.$file->ulid;

        return $ext !== '' ? $base.'.'.$ext : $base;
    }
}
