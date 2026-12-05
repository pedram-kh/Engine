<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Core\Storage\ByteSniffer;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Enums\BrandFileType;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Brands\Services\BrandFileUploadService;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\ClientFileLimits;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireFile;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireUpload;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PL-6X.1 ruling 6: files a brand's person sends from the portal, straight to the object store in parts (the footage storage seam),
 * up to 300 MB each. The finished file becomes a Client file of the brand (with its type) and is linked to the question it answers.
 *
 * Every call re-reads the person under a shared lock, so a person removed a moment ago can neither start, finish, remove nor download.
 * The upload row is found through the person's OWN questionnaire; another brand's upload, a missing one and one that is not yours are
 * the same fixed 404. The type is decided from the BYTES at the end ({@see ByteSniffer}); the name and declared type only choose the check.
 * A signed link is returned to the caller and is never logged, audited or kept. Audit payloads: ulids and the question key, never a name.
 */
final class QuestionnaireFiles
{
    public function __construct(
        private readonly FootageStorage $storage,
        private readonly QuestionnaireService $questionnaires,
    ) {}

    /**
     * @return array{upload: string, part_bytes: int, part_count: int, max_bytes: int}
     *
     * @throws QuestionnaireRefused
     */
    public function start(ClientPerson $person, string $questionKey, string $filename, int $bytes, ?string $mime): array
    {
        $question = QuestionnaireDefinition::find($questionKey) ?? throw QuestionnaireRefused::notFound();
        if (! $question->takesFiles()) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::QUESTION_TAKES_NO_FILE, 'This question does not take files.');
        }
        if ($bytes < 1) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_EMPTY, 'That file is empty.');
        }
        if ($bytes > ClientFileLimits::MAX_BYTES) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_TOO_LARGE, 'That file is over 300 MB.');
        }
        $name = self::cleanName($filename);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $type = ClientFileLimits::TYPES[$ext] ?? null;
        $declared = strtolower(trim((string) $mime));
        if ($type === null || (! in_array($declared, ClientFileLimits::BLANK_MIME, true) && ! in_array($declared, $type[2], true))) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_TYPE_NOT_ALLOWED, 'That kind of file is not accepted.');
        }

        return DB::transaction(function () use ($person, $question, $name, $ext, $type, $declared, $bytes): array {
            $this->questionnaires->livePerson($person);
            $q = $this->lockedQuestionnaire($person);
            if ($this->countFor($q, $question->key) >= $question->maxFiles) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::FILE_LIMIT_REACHED, 'This question already has the most files it takes.');
            }
            [$agency, $brand] = $this->owners($q);
            $key = BrandFileUploadService::prefix($agency, $brand).Str::ulid().'.'.$ext;
            try {
                $uploadId = $this->storage->createMultipart($key, $type[1]);
            } catch (FootageStorageFailed) {
                throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The upload could not start right now. Try again in a moment.');
            }
            $row = BrandQuestionnaireUpload::query()->create([
                'agency_id' => $q->agency_id,
                'questionnaire_id' => $q->id,
                'question_key' => $question->key,
                'client_person_id' => $person->id,
                'status' => BrandQuestionnaireUpload::UPLOADING,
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
     * Links for some parts of an open upload. The links are returned and never kept.
     *
     * @param  list<int>  $numbers
     * @return array{parts: list<array{number: int, url: string, bytes: int}>, expires_in: int}
     */
    public function signParts(ClientPerson $person, string $uploadUlid, array $numbers): array
    {
        $this->questionnaires->livePerson($person);
        $up = $this->own($person, $uploadUlid);
        if ($up->status !== BrandQuestionnaireUpload::UPLOADING || $up->s3_upload_id === null) {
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
        BrandQuestionnaireUpload::query()->withoutGlobalScopes()->whereKey($up->id)->where('status', BrandQuestionnaireUpload::UPLOADING)
            ->update(['last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(ClientFileLimits::IDLE_DAYS)]);

        return ['parts' => $out, 'expires_in' => ClientFileLimits::PART_URL_MINUTES * 60];
    }

    /**
     * Which parts the store holds (what a reopened page asks first).
     *
     * @return array{upload: string, status: string, parts: list<int>}
     */
    public function resume(ClientPerson $person, string $uploadUlid): array
    {
        $this->questionnaires->livePerson($person);
        $up = $this->own($person, $uploadUlid);
        $parts = [];
        if ($up->status === BrandQuestionnaireUpload::UPLOADING && $up->s3_upload_id !== null) {
            try {
                $parts = array_keys($this->storage->listParts($up->object_key, $up->s3_upload_id) ?? []);
            } catch (FootageStorageFailed) {
                throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.');
            }
        }

        return ['upload' => $up->ulid, 'status' => $up->status, 'parts' => array_values($parts)];
    }

    /**
     * Finish the upload: assemble, check size and BYTES, then make it a Client file linked to the question. Safe to repeat.
     *
     * @return array<string, mixed> the file (ulid, name, size, type)
     */
    public function complete(ClientPerson $person, string $uploadUlid): array
    {
        $up = DB::transaction(function () use ($person, $uploadUlid): ?BrandQuestionnaireUpload {
            $this->questionnaires->livePerson($person);
            $this->own($person, $uploadUlid);
            $row = BrandQuestionnaireUpload::query()->where('ulid', $uploadUlid)->lockForUpdate()->firstOrFail();
            if ($row->status === BrandQuestionnaireUpload::DONE) {
                return null;
            }
            if ($row->status === BrandQuestionnaireUpload::COMPLETING && $row->last_activity_at->greaterThan(Carbon::now()->subSeconds(ClientFileLimits::STUCK_SECONDS))) {
                throw new QuestionnaireRefused(409, 'upload_completing', 'That upload is being finished.');
            }
            if (! in_array($row->status, [BrandQuestionnaireUpload::UPLOADING, BrandQuestionnaireUpload::COMPLETING], true)) {
                throw new QuestionnaireRefused(409, 'upload_not_open', 'That upload is not open any more.');
            }
            if ($row->expires_at->isPast()) {
                throw new QuestionnaireRefused(410, 'upload_expired', 'That upload expired. Start it again.');
            }
            $row->forceFill(['status' => BrandQuestionnaireUpload::COMPLETING, 'last_activity_at' => Carbon::now()])->save();

            return $row;
        });
        if ($up === null) {
            return $this->fileOfUpload($uploadUlid);
        }

        $size = $this->verify($up);

        return DB::transaction(function () use ($person, $up, $size): array {
            try {
                $this->questionnaires->livePerson($person);
            } catch (QuestionnaireRefused $e) {
                // The person was removed while the file was being finished: nothing of it is kept.
                $this->discard($up);
                throw $e;
            }
            $q = $this->lockedQuestionnaire($person);
            $fresh = BrandQuestionnaireUpload::query()->whereKey($up->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === BrandQuestionnaireUpload::DONE) {
                return $this->fileOfUpload($fresh->ulid);
            }
            $type = ClientFileLimits::TYPES[strtolower(pathinfo($fresh->object_key, PATHINFO_EXTENSION))] ?? null;
            $question = QuestionnaireDefinition::find($fresh->question_key);
            if ($type === null || $question === null) {
                throw QuestionnaireRefused::notFound();
            }
            [$agency, $brand] = $this->owners($q);
            $file = BrandFile::query()->create([
                'agency_id' => $q->agency_id,
                'brand_id' => $q->brand_id,
                'original_filename' => $fresh->original_filename,
                'storage_key' => $fresh->object_key,
                'mime_type' => $type[1],
                'size_bytes' => $size,
                'file_type' => BrandFileType::from($question->fileType),
                'uploaded_by_user_id' => null,
                'uploaded_by_client_person_id' => $person->id,
            ]);
            BrandQuestionnaireFile::query()->create([
                'agency_id' => $q->agency_id,
                'questionnaire_id' => $q->id,
                'question_key' => $fresh->question_key,
                'brand_file_id' => $file->id,
                'added_by_client_person_id' => $person->id,
            ]);
            $fresh->forceFill(['status' => BrandQuestionnaireUpload::DONE, 'last_activity_at' => Carbon::now(), 's3_upload_id' => null])->save();
            Audit::log(
                action: AuditAction::QuestionnaireFileAdded,
                actor: $person,
                actorType: 'client_person',
                subject: $file,
                agencyId: $q->agency_id,
                metadata: ['questionnaire' => $q->ulid, 'question' => $fresh->question_key, 'file' => $file->ulid, 'brand' => $brand->ulid],
            );
            $this->questionnaires->afterSubmitChange($q, $person);
            unset($agency);

            return self::present($file, $fresh->question_key);
        });
    }

    /** Abandon an open upload. Nothing of it is kept. */
    public function abort(ClientPerson $person, string $uploadUlid): void
    {
        $up = DB::transaction(function () use ($person, $uploadUlid): ?BrandQuestionnaireUpload {
            $this->questionnaires->livePerson($person);
            $this->own($person, $uploadUlid);
            $row = BrandQuestionnaireUpload::query()->where('ulid', $uploadUlid)->lockForUpdate()->firstOrFail();
            if (! in_array($row->status, [BrandQuestionnaireUpload::UPLOADING, BrandQuestionnaireUpload::COMPLETING], true)) {
                return null;
            }
            $row->forceFill(['status' => BrandQuestionnaireUpload::ABORTED])->save();

            return $row;
        });
        if ($up !== null) {
            $this->discard($up);
        }
    }

    /** A person of the brand removes a file from the questionnaire: the object first, then the Client file and its link. */
    public function remove(ClientPerson $person, string $fileUlid): void
    {
        DB::transaction(function () use ($person, $fileUlid): void {
            $this->questionnaires->livePerson($person);
            $q = $this->lockedQuestionnaire($person);
            [$file, $link] = $this->linked($q, $fileUlid);
            [$agency, $brand] = $this->owners($q);
            try {
                $this->storage->delete($file->storage_key);
            } catch (FootageStorageFailed) {
                throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The file could not be removed right now. Try again in a moment.');
            }
            $question = $link->question_key;
            $link->delete();
            $file->delete();
            Audit::log(
                action: AuditAction::QuestionnaireFileRemoved,
                actor: $person,
                actorType: 'client_person',
                subject: $file,
                agencyId: $q->agency_id,
                metadata: ['questionnaire' => $q->ulid, 'question' => $question, 'file' => $file->ulid, 'brand' => $brand->ulid],
            );
            $this->questionnaires->afterSubmitChange($q, $person);
            unset($agency);
        });
    }

    /** A short-lived signed link to read one file, forced to download. Returned, never logged or kept. */
    public function download(ClientPerson $person, string $fileUlid): string
    {
        $this->questionnaires->livePerson($person);
        $q = $this->questionnaires->forBrand($person->brand_id) ?? throw QuestionnaireRefused::notFound();
        [$file] = $this->linked($q, $fileUlid);
        try {
            return $this->storage->presignGet($file->storage_key, ClientFileLimits::DOWNLOAD_URL_MINUTES, 'attachment; filename="'.self::downloadName($file).'"', $file->mime_type);
        } catch (FootageStorageFailed) {
            throw new QuestionnaireRefused(502, QuestionnaireRefused::STORAGE_UNAVAILABLE, 'The file could not be read right now. Try again in a moment.');
        }
    }

    /**
     * What the portal and the agency page show of one file: ulid, name, size, type, question. No storage key, no link.
     *
     * @return array<string, mixed>
     */
    public static function present(BrandFile $file, string $questionKey): array
    {
        return ['id' => $file->ulid, 'question' => $questionKey, 'name' => $file->original_filename, 'size_bytes' => (int) $file->size_bytes, 'type' => $file->file_type->value, 'added_at' => $file->created_at?->toIso8601String()];
    }

    /** Close the upload row and delete what the store holds. A failed delete is left to the sweeper (the row is `aborted`). */
    public function discard(BrandQuestionnaireUpload $up): void
    {
        $up->forceFill(['status' => BrandQuestionnaireUpload::ABORTED])->save();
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

    /** A file name from a device: the last path part, no control or direction characters, at most 255 characters. */
    public static function cleanName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u', '', $name);
        $name = trim($name);

        return mb_substr($name === '' ? 'file' : $name, 0, ClientFileLimits::FILENAME_MAX);
    }

    /** Step B: assemble, then size and BYTES. A wrong type is deleted at once. */
    private function verify(BrandQuestionnaireUpload $up): int
    {
        $key = $up->object_key;
        try {
            $parts = $up->s3_upload_id === null ? null : $this->storage->listParts($key, $up->s3_upload_id);
            if ($parts !== null) {
                $etags = [];
                for ($n = 1; $n <= FootageLimits::partCount($up->declared_bytes); $n++) {
                    if (! isset($parts[$n]) || $parts[$n]['size'] !== FootageLimits::partLength($up->declared_bytes, $n)) {
                        $up->forceFill(['status' => BrandQuestionnaireUpload::UPLOADING])->save();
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

    private function lockedQuestionnaire(ClientPerson $person): BrandQuestionnaire
    {
        return BrandQuestionnaire::query()->where('brand_id', $person->brand_id)->whereNotNull('sent_at')->lockForUpdate()->first() ?? throw QuestionnaireRefused::notFound();
    }

    /** @return array{0: Agency, 1: Brand} */
    private function owners(BrandQuestionnaire $q): array
    {
        $agency = Agency::query()->whereKey($q->agency_id)->first();
        $brand = Brand::withTrashed()->whereKey($q->brand_id)->first();
        if ($agency === null || $brand === null) {
            throw QuestionnaireRefused::notFound();
        }

        return [$agency, $brand];
    }

    private function own(ClientPerson $person, string $uploadUlid): BrandQuestionnaireUpload
    {
        $q = $this->questionnaires->forBrand($person->brand_id) ?? throw QuestionnaireRefused::notFound();

        return BrandQuestionnaireUpload::query()->where('ulid', $uploadUlid)->where('questionnaire_id', $q->id)->first() ?? throw QuestionnaireRefused::notFound();
    }

    /** @return array{0: BrandFile, 1: BrandQuestionnaireFile} */
    private function linked(BrandQuestionnaire $q, string $fileUlid): array
    {
        $file = BrandFile::query()->where('ulid', $fileUlid)->where('brand_id', $q->brand_id)->first() ?? throw QuestionnaireRefused::notFound();
        $link = BrandQuestionnaireFile::query()->where('questionnaire_id', $q->id)->where('brand_file_id', $file->id)->first() ?? throw QuestionnaireRefused::notFound();

        return [$file, $link];
    }

    /** Files already on a question plus uploads still open for it. */
    private function countFor(BrandQuestionnaire $q, string $key): int
    {
        $files = BrandQuestionnaireFile::query()->where('questionnaire_id', $q->id)->where('question_key', $key)
            ->join('brand_files', 'brand_files.id', '=', 'brand_questionnaire_files.brand_file_id')->whereNull('brand_files.deleted_at')->count();
        $open = BrandQuestionnaireUpload::query()->where('questionnaire_id', $q->id)->where('question_key', $key)
            ->whereIn('status', [BrandQuestionnaireUpload::UPLOADING, BrandQuestionnaireUpload::COMPLETING])->where('expires_at', '>', Carbon::now())->count();

        return $files + $open;
    }

    /** @return array<string, mixed> */
    private function fileOfUpload(string $uploadUlid): array
    {
        $up = BrandQuestionnaireUpload::query()->where('ulid', $uploadUlid)->firstOrFail();
        $file = BrandFile::query()->where('storage_key', $up->object_key)->firstOrFail();

        return self::present($file, $up->question_key);
    }

    private static function downloadName(BrandFile $file): string
    {
        $ext = pathinfo($file->storage_key, PATHINFO_EXTENSION);
        $base = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($file->original_filename, PATHINFO_FILENAME));
        $base = trim($base, '-') ?: 'file-'.$file->ulid;

        return $ext !== '' ? $base.'.'.$ext : $base;
    }
}
