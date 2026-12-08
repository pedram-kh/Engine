<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;

/**
 * PL-7.2 Stage 2: the thumbnails' short inline links, made inside the READ answers (the upload page, the deliverables, the job rows)
 * instead of one link call per tile. One call per tile would meet the `footage-link` limit (30 a minute) on a wave of 18 ads.
 *
 * Read only: a link is signed locally by the store, never stored and never logged. Only a READY thumbnail of an UPLOADED version whose
 * object still exists gets one; anything else, or a store that cannot sign, gives no link and the screens draw the placeholder.
 * The caller decides who may see the version (the same rule as the link route, {@see EditingAccess::worksOn()}).
 */
final class AdThumbnailLinks
{
    /**
     * @param  list<int>  $versionIds
     * @return array<int, string> version id => link (only for the versions that have one)
     */
    public static function forVersions(array $versionIds): array
    {
        if ($versionIds === []) {
            return [];
        }
        $rows = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', array_values(array_unique($versionIds)))
            ->where('status', EditingAdVersion::UPLOADED)->where('thumb_status', EditingAdVersion::THUMB_READY)
            ->whereNotNull('thumb_object_key')->whereNull('object_deleted_at')->get(['id', 'thumb_object_key']);
        $storage = app(FootageStorage::class);
        $out = [];
        foreach ($rows as $v) {
            try {
                $out[$v->id] = $storage->presignGet((string) $v->thumb_object_key, AdThumbnail::LINK_MINUTES, 'inline', AdThumbnail::MIME);
            } catch (FootageStorageFailed) {
                // No link: the placeholder is drawn.
            }
        }

        return $out;
    }
}
