<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Core\Enums\Locale;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Models\ClientPerson;

/** The language of a portal mail (PL-4.1): the person's own choice, else the brand's default language, else `en`; always one of the 24. */
final class PortalLocale
{
    public static function for(ClientPerson $person, Brand $brand): string
    {
        foreach ([$person->preferred_language, $brand->default_language] as $candidate) {
            if (is_string($candidate) && in_array($candidate, Locale::UI_LOCALES, true)) {
                return $candidate;
            }
        }

        return 'en';
    }
}
