<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PL-7.1 (plan §1.2 P7, Q11; moved into PL-7.1 by the Stage 1 prompt): a brand's editing kit. Any file type up to 500 MB, uploaded and
 * removed by admin and manager, read (listed and downloaded) by the team and by an editor who holds a job of that brand. We never open,
 * sniff or preview these files: they are only stored and handed out as `application/octet-stream`, `attachment`.
 *
 * The upload is the existing resumable one (the storage seam of footage, 16 MiB parts signed in batches, resume from the parts the store
 * holds) with ITS OWN finishing step, in three phases like the client files: (A) under the row lock mark the row `completing`; (B) with no
 * lock, assemble and check the size against what was announced; (C) under the brand lock and the row lock make it `ready`. A step B that
 * finds parts missing puts the row back to `uploading`; a size that differs discards the object. The object key holds ulids only
 * (`agencies/{agency}/brands/{brand}/editing-kit/{ulid}`), never the file name.
 */
final class BrandKit
{
    public const int MAX_BYTES = 524_288_000;

    public const int IDLE_DAYS = 2;

    public const int MAX_OPEN_UPLOADS = 3;

    public const int MAX_FILES = 200;

    public const int LINK_MINUTES = 5;

    public const int STUCK_SECONDS = 60;

    public function __construct(private readonly FootageStorage $storage) {}

    /** @return list<array<string, mixed>> the ready files of a brand, newest first */
    public static function presentList(int $brandId): array
    {
        return array_values(BrandEditingKitFile::query()->withoutGlobalScopes()->where('brand_id', $brandId)->where('status', BrandEditingKitFile::READY)->whereNull('deleted_at')
            ->orderByDesc('id')->get()->map(static fn (BrandEditingKitFile $f): array => self::present($f))->all());
    }

    /** @return array<string, mixed> */
    public static function present(BrandEditingKitFile $f): array
    {
        return ['id' => $f->ulid, 'kind' => $f->kind, 'name' => $f->original_filename, 'bytes' => $f->size_bytes ?? $f->declared_bytes, 'status' => $f->status, 'added_at' => $f->completed_at?->toIso8601String()];
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws EditingRefused
     */
    public function list(Agency $agency, User $user, string $brandUlid): array
    {
        $brand = $this->readableBrand($agency, $user, $brandUlid);

        return self::presentList($brand->id);
    }

    /**
     * @return array{upload: string, part_bytes: int, part_count: int, max_bytes: int}
     *
     * @throws EditingRefused
     */
    public function start(Agency $agency, User $actor, string $brandUlid, string $filename, int $bytes, ?string $mime, string $kind): array
    {
        EditingAccess::assertManager($actor);
        $brand = $this->brand($agency, $brandUlid);
        if ($bytes < 1) {
            throw new EditingRefused(EditingRefused::EMPTY, 'That file is empty.', 422);
        }
        if ($bytes > self::MAX_BYTES) {
            throw new EditingRefused(EditingRefused::TOO_LARGE, 'That file is over 500 MB.', 422);
        }
        if (! in_array($kind, BrandEditingKitFile::KINDS, true)) {
            throw new EditingRefused(EditingRefused::INVALID, 'Choose what kind of file this is.', 422, ['field' => 'kind']);
        }
        $name = self::cleanName($filename);

        return DB::transaction(function () use ($brand, $actor, $name, $bytes, $mime, $kind): array {
            $locked = Brand::withTrashed()->withoutGlobalScopes()->whereKey($brand->id)->lockForUpdate()->firstOrFail();
            $open = BrandEditingKitFile::query()->withoutGlobalScopes()->where('brand_id', $locked->id)->whereIn('status', [BrandEditingKitFile::UPLOADING, BrandEditingKitFile::COMPLETING])
                ->where('expires_at', '>', Carbon::now());
            if ((clone $open)->where('uploaded_by_user_id', $actor->id)->count() >= self::MAX_OPEN_UPLOADS) {
                throw new EditingRefused(EditingRefused::TOO_MANY_OPEN_UPLOADS, 'Finish or cancel an upload before you start another.', 422);
            }
            $ready = BrandEditingKitFile::query()->withoutGlobalScopes()->where('brand_id', $locked->id)->where('status', BrandEditingKitFile::READY)->whereNull('deleted_at')->count();
            if ($ready + (clone $open)->count() >= self::MAX_FILES) {
                throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This brand\'s kit holds the most files it can.', 422);
            }
            $ulid = (string) Str::ulid();
            $key = 'agencies/'.Agency::query()->whereKey($locked->agency_id)->value('ulid').'/brands/'.$locked->ulid.'/editing-kit/'.strtolower($ulid);
            try {
                $uploadId = $this->storage->createMultipart($key, 'application/octet-stream');
            } catch (FootageStorageFailed) {
                throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The upload could not start right now. Try again in a moment.', 502);
            }
            $now = Carbon::now();
            $row = BrandEditingKitFile::query()->create([
                'agency_id' => $locked->agency_id, 'brand_id' => $locked->id, 'kind' => $kind, 'status' => BrandEditingKitFile::UPLOADING,
                'original_filename' => $name, 'declared_mime' => $mime === null || trim($mime) === '' ? null : mb_substr(strtolower(trim($mime)), 0, 120),
                'object_key' => $key, 's3_upload_id' => $uploadId, 'part_size' => FootageLimits::PART_BYTES, 'declared_bytes' => $bytes,
                'uploaded_by_user_id' => $actor->id, 'started_at' => $now, 'last_activity_at' => $now, 'expires_at' => $now->copy()->addDays(self::IDLE_DAYS),
            ]);

            return ['upload' => $row->ulid, 'part_bytes' => FootageLimits::PART_BYTES, 'part_count' => FootageLimits::partCount($bytes), 'max_bytes' => self::MAX_BYTES];
        });
    }

    /**
     * @param  list<int>  $numbers
     * @return array{parts: list<array{number: int, url: string, bytes: int}>, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function signParts(Agency $agency, User $actor, string $uploadUlid, array $numbers): array
    {
        EditingAccess::assertManager($actor);
        $up = $this->upload($agency, $uploadUlid);
        if ($up->status !== BrandEditingKitFile::UPLOADING || $up->s3_upload_id === null) {
            throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
        }
        if ($up->expires_at->isPast()) {
            throw new EditingRefused(EditingRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
        }
        $numbers = array_values(array_unique($numbers));
        $count = FootageLimits::partCount($up->declared_bytes);
        if ($numbers === [] || count($numbers) > FootageLimits::SIGN_BATCH) {
            throw new EditingRefused(EditingRefused::INVALID, 'Ask for between 1 and '.FootageLimits::SIGN_BATCH.' parts at a time.', 422);
        }
        $out = [];
        try {
            foreach ($numbers as $n) {
                if ($n < 1 || $n > $count) {
                    throw new EditingRefused(EditingRefused::INVALID, 'There is no such part.', 422);
                }
                $len = FootageLimits::partLength($up->declared_bytes, $n);
                $out[] = ['number' => $n, 'bytes' => $len, 'url' => $this->storage->presignPart($up->object_key, $up->s3_upload_id, $n, $len, FootageLimits::PART_URL_MINUTES)];
            }
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The upload could not continue right now. Try again in a moment.', 502);
        }
        BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($up->id)->where('status', BrandEditingKitFile::UPLOADING)
            ->update(['last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(self::IDLE_DAYS)]);

        return ['parts' => $out, 'expires_in' => FootageLimits::PART_URL_MINUTES * 60];
    }

    /**
     * @return array{upload: string, status: string, parts: list<int>}
     *
     * @throws EditingRefused
     */
    public function resume(Agency $agency, User $actor, string $uploadUlid): array
    {
        EditingAccess::assertManager($actor);
        $up = $this->upload($agency, $uploadUlid);
        $parts = [];
        if ($up->status === BrandEditingKitFile::UPLOADING && $up->s3_upload_id !== null) {
            try {
                $parts = array_keys($this->storage->listParts($up->object_key, $up->s3_upload_id) ?? []);
            } catch (FootageStorageFailed) {
                throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.', 502);
            }
        }

        return ['upload' => $up->ulid, 'status' => $up->status, 'parts' => array_values(array_map('intval', $parts))];
    }

    /**
     * The kit's own finishing step (A, B, C above). Safe to repeat: a finished file answers with itself.
     *
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function complete(Agency $agency, User $actor, string $uploadUlid): array
    {
        EditingAccess::assertManager($actor);
        $found = $this->upload($agency, $uploadUlid);
        $up = DB::transaction(function () use ($found): ?BrandEditingKitFile {
            $row = BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($row->status === BrandEditingKitFile::READY) {
                return null;
            }
            if ($row->status === BrandEditingKitFile::COMPLETING && $row->last_activity_at->greaterThan(Carbon::now()->subSeconds(self::STUCK_SECONDS))) {
                throw new EditingRefused(EditingRefused::UPLOAD_COMPLETING, 'That upload is being finished.', 409);
            }
            if (! in_array($row->status, [BrandEditingKitFile::UPLOADING, BrandEditingKitFile::COMPLETING], true)) {
                throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            if ($row->expires_at->isPast()) {
                throw new EditingRefused(EditingRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            $row->forceFill(['status' => BrandEditingKitFile::COMPLETING, 'last_activity_at' => Carbon::now()])->save();

            return $row;
        });
        if ($up === null) {
            return self::present(BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail());
        }

        $size = $this->verify($up);

        $done = DB::transaction(function () use ($up, $size, $actor): ?BrandEditingKitFile {
            $brand = Brand::withTrashed()->withoutGlobalScopes()->whereKey($up->brand_id)->lockForUpdate()->first();
            $fresh = BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($up->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === BrandEditingKitFile::READY) {
                return $fresh;
            }
            if ($brand === null || $brand->trashed() || $fresh->status !== BrandEditingKitFile::COMPLETING) {
                return null;
            }
            $fresh->forceFill(['status' => BrandEditingKitFile::READY, 'size_bytes' => $size, 'completed_at' => Carbon::now(), 'last_activity_at' => Carbon::now(), 's3_upload_id' => null])->save();
            Audit::log(action: AuditAction::EditingKitFileAdded, actor: $actor, subject: $fresh, metadata: ['kit_file_id' => $fresh->id, 'brand_id' => $fresh->brand_id, 'kit_kind' => $fresh->kind, 'kit_bytes' => $size], agencyId: $fresh->agency_id);

            return $fresh;
        });
        if ($done === null) {
            $this->discard($up);

            throw EditingRefused::notFound();
        }

        return self::present($done);
    }

    /** Abandon an open upload. Nothing of it is kept. @throws EditingRefused */
    public function abort(Agency $agency, User $actor, string $uploadUlid): void
    {
        EditingAccess::assertManager($actor);
        $found = $this->upload($agency, $uploadUlid);
        $up = DB::transaction(function () use ($found): ?BrandEditingKitFile {
            $row = BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if (! in_array($row->status, [BrandEditingKitFile::UPLOADING, BrandEditingKitFile::COMPLETING], true)) {
                return null;
            }
            $row->forceFill(['status' => BrandEditingKitFile::ABORTED])->save();

            return $row;
        });
        if ($up !== null) {
            $this->discard($up);
        }
    }

    /** Remove a ready file: the object first, then the row (soft). @throws EditingRefused */
    public function remove(Agency $agency, User $actor, string $fileUlid): void
    {
        EditingAccess::assertManager($actor);
        $found = $this->readyFile($agency, $fileUlid);
        DB::transaction(function () use ($found, $actor): void {
            $row = BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($found->id)->whereNull('deleted_at')->lockForUpdate()->first() ?? throw EditingRefused::notFound();
            try {
                $this->storage->delete($row->object_key);
            } catch (FootageStorageFailed) {
                throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The file could not be removed right now. Try again in a moment.', 502);
            }
            $row->forceFill(['deleted_at' => Carbon::now(), 'object_deleted_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingKitFileRemoved, actor: $actor, subject: $row, metadata: ['kit_file_id' => $row->id, 'brand_id' => $row->brand_id, 'kit_kind' => $row->kind], agencyId: $row->agency_id);
        });
    }

    /**
     * A short link to download one ready file (`attachment`, octet-stream, named from its kind and ulid). Returned, never stored or logged.
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function link(Agency $agency, User $user, string $fileUlid): array
    {
        $file = $this->readyFile($agency, $fileUlid);
        $this->readableBrand($agency, $user, (string) Brand::withTrashed()->withoutGlobalScopes()->whereKey($file->brand_id)->value('ulid'));
        $ext = strtolower(pathinfo($file->original_filename, PATHINFO_EXTENSION));
        $name = 'kit-'.$file->kind.'-'.strtolower($file->ulid).(preg_match('/^[a-z0-9]{1,10}$/', $ext) === 1 ? '.'.$ext : '');
        try {
            $url = $this->storage->presignGet($file->object_key, self::LINK_MINUTES, 'attachment; filename="'.$name.'"', 'application/octet-stream');
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The link could not be made right now. Try again in a moment.', 502);
        }
        Audit::log(action: AuditAction::EditingKitFileDownloaded, actor: $user, subject: $file, metadata: ['kit_file_id' => $file->id, 'brand_id' => $file->brand_id], agencyId: $file->agency_id);

        return ['url' => $url, 'expires_in' => self::LINK_MINUTES * 60];
    }

    /** Close the row and delete what the store holds. A failed delete is left as it is (the row says `aborted`). */
    public function discard(BrandEditingKitFile $up): void
    {
        $up->forceFill(['status' => BrandEditingKitFile::ABORTED])->save();
        try {
            if ($up->s3_upload_id !== null) {
                $this->storage->abort($up->object_key, $up->s3_upload_id);
            }
            $this->storage->delete($up->object_key);
            $up->forceFill(['s3_upload_id' => null, 'object_deleted_at' => Carbon::now()])->save();
        } catch (FootageStorageFailed) {
            // left for a later sweep
        }
    }

    public static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[^\P{C}]+/u', '', basename(str_replace('\\', '/', $name))));

        return mb_substr($name === '' ? 'file' : $name, 0, 255);
    }

    /** Step B: assemble, then the size. @throws EditingRefused */
    private function verify(BrandEditingKitFile $up): int
    {
        try {
            $parts = $up->s3_upload_id === null ? null : $this->storage->listParts($up->object_key, $up->s3_upload_id);
            if ($parts !== null) {
                $etags = [];
                for ($n = 1; $n <= FootageLimits::partCount($up->declared_bytes); $n++) {
                    if (! isset($parts[$n]) || $parts[$n]['size'] !== FootageLimits::partLength($up->declared_bytes, $n)) {
                        $up->forceFill(['status' => BrandEditingKitFile::UPLOADING])->save();
                        throw new EditingRefused(EditingRefused::PARTS_MISSING, 'Some of the file has not arrived yet.', 409);
                    }
                    $etags[$n] = $parts[$n]['etag'];
                }
                $this->storage->complete($up->object_key, (string) $up->s3_upload_id, $etags);
            }
            $size = $this->storage->size($up->object_key);
            if ($size === null) {
                $this->discard($up);
                throw new EditingRefused(EditingRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            if ($size !== $up->declared_bytes || $size > self::MAX_BYTES) {
                $this->discard($up);
                throw new EditingRefused(EditingRefused::SIZE_MISMATCH, 'The file that arrived is not the size that was announced.', 422);
            }
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The file could not be finished right now. Try again in a minute.', 502);
        }

        return $size;
    }

    /** @throws EditingRefused */
    private function brand(Agency $agency, string $brandUlid): Brand
    {
        return Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $brandUlid)->whereNull('deleted_at')->first() ?? throw EditingRefused::notFound();
    }

    /** The team reads every brand's kit; an editor only the kit of a brand they hold a job of. @throws EditingRefused */
    private function readableBrand(Agency $agency, User $user, string $brandUlid): Brand
    {
        $brand = $this->brand($agency, $brandUlid);
        if (EditingAccess::isTeam($user)) {
            return $brand;
        }
        if (EditingAccess::isEditor($user)) {
            $waveIds = Wave::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->pluck('id')->all();
            $holds = EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('editor_user_id', $user->id)->whereIn('wave_id', $waveIds)->exists();
            if ($holds) {
                return $brand;
            }
        }

        throw EditingRefused::notFound();
    }

    /** @throws EditingRefused */
    private function upload(Agency $agency, string $uploadUlid): BrandEditingKitFile
    {
        return BrandEditingKitFile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $uploadUlid)->whereNull('deleted_at')->first() ?? throw EditingRefused::notFound();
    }

    /** @throws EditingRefused */
    private function readyFile(Agency $agency, string $fileUlid): BrandEditingKitFile
    {
        return BrandEditingKitFile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $fileUlid)->where('status', BrandEditingKitFile::READY)->whereNull('deleted_at')->first()
            ?? throw EditingRefused::notFound();
    }
}
