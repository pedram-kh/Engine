<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;

/**
 * PL-8, RQ12 (ruled 2026-12-09): the short-lived signed bucket links for the brand's ad videos and thumbnails. The four conditions:
 *  1. a link is made only AFTER the client wall passed for that exact sent version (the caller holds an item from {@see ClientAdWall});
 *  2. it never points at an unsent version or raw footage: the object key is read from the ITEM's version row only (no parameter);
 *  3. lifetimes are the constants below (pinned by `ClientAdMediaTest`);
 *  4. a link is never logged, stored, mailed or put in a notification: it lives only in the `no-store` answer.
 * This replaces PL-4.2 ruling 13 for ad videos and thumbnails only; concept, script and creator images stay streamed.
 */
final class ClientAdMedia
{
    /** Play: 15 minutes. */
    public const int PLAY_SECONDS = 900;

    /** Thumbnails: 15 minutes. */
    public const int THUMBNAIL_SECONDS = 900;

    /** Downloads (PL-8 Part 2): 5 minutes. */
    public const int DOWNLOAD_SECONDS = 300;

    /**
     * The inline link of the item's SENT version.
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws EditingRefused
     */
    public static function play(ClientAdBatchItem $item): array
    {
        $v = self::sentVersion($item) ?? throw EditingRefused::notFound();
        try {
            $url = app(FootageStorage::class)->presignGet($v->object_key, intdiv(self::PLAY_SECONDS, 60), 'inline', FootageLimits::mimeOf($v->container));
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The video could not be loaded right now. Try again in a moment.', 502);
        }

        return ['url' => $url, 'expires_in' => self::PLAY_SECONDS];
    }

    /**
     * PL-8 Part 2: the attachment link of the item's SENT version, 5 minutes, under the neutral name the caller built (RQ13).
     *
     * @return array{url: string, expires_in: int, file_name: string}
     *
     * @throws EditingRefused
     */
    public static function download(ClientAdBatchItem $item, string $fileName): array
    {
        $v = self::sentVersion($item) ?? throw EditingRefused::notFound();
        $name = $fileName.'.'.($v->container === 'mov' ? 'mov' : 'mp4');
        try {
            $url = app(FootageStorage::class)->presignGet($v->object_key, intdiv(self::DOWNLOAD_SECONDS, 60), 'attachment; filename="'.$name.'"', 'application/octet-stream');
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The link could not be made right now. Try again in a moment.', 502);
        }

        return ['url' => $url, 'expires_in' => self::DOWNLOAD_SECONDS, 'file_name' => $name];
    }

    /**
     * The thumbnails of the SENT versions of these items, for the read answers (no link when there is no ready thumbnail or the store
     * cannot sign; the screen draws the placeholder).
     *
     * @param  iterable<ClientAdBatchItem>  $items
     * @return array<int, string> item id => link
     */
    public static function thumbnails(iterable $items): array
    {
        $byVersion = [];
        foreach ($items as $i) {
            $byVersion[$i->ad_version_id][] = $i->id;
        }
        if ($byVersion === []) {
            return [];
        }
        $rows = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', array_keys($byVersion))
            ->where('status', EditingAdVersion::UPLOADED)->where('thumb_status', EditingAdVersion::THUMB_READY)
            ->whereNotNull('thumb_object_key')->whereNull('object_deleted_at')->get(['id', 'thumb_object_key']);
        $storage = app(FootageStorage::class);
        $out = [];
        foreach ($rows as $v) {
            try {
                $url = $storage->presignGet((string) $v->thumb_object_key, intdiv(self::THUMBNAIL_SECONDS, 60), 'inline', AdThumbnail::MIME);
            } catch (FootageStorageFailed) {
                continue;
            }
            foreach ($byVersion[$v->id] as $itemId) {
                $out[$itemId] = $url;
            }
        }

        return $out;
    }

    /** The version the item names, if it is still a playable upload (an erased creator's file is gone: no link). */
    private static function sentVersion(ClientAdBatchItem $item): ?EditingAdVersion
    {
        return EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->where('agency_id', $item->agency_id)
            ->where('status', EditingAdVersion::UPLOADED)->whereNull('object_deleted_at')->first();
    }
}
