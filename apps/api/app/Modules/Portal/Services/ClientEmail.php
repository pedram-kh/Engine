<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use Normalizer;

/**
 * The one way an address is turned into its lookup key (PL-4.1). Trim, Unicode NFKC, lower-case, domain to ASCII
 * (IDN). Dots and `+tags` in the local part are NOT touched: they can be different mailboxes.
 *
 * Returns null for anything that is not a single plain address: control characters, spaces, `<>,;"`, more than one `@`,
 * an empty side, or more than 320 characters. Used for typing AND for the sign-in request, so both sides agree.
 */
final class ClientEmail
{
    public static function normalise(string $raw): ?string
    {
        $value = trim($raw);
        if ($value === '' || mb_strlen($value) > 320) {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F\s<>,;"\\\\]/u', $value) === 1) {
            return null;
        }
        if (substr_count($value, '@') !== 1) {
            return null;
        }

        $nfkc = Normalizer::normalize($value, Normalizer::FORM_KC);
        if (! is_string($nfkc)) {
            return null;
        }
        [$local, $domain] = explode('@', mb_strtolower($nfkc), 2);
        if ($local === '' || $domain === '' || strlen($local) > 64 || ! str_contains($domain, '.')) {
            return null;
        }

        $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if (! is_string($ascii) || $ascii === '' || strlen($ascii) > 253) {
            return null;
        }

        $key = $local.'@'.$ascii;

        return strlen($key) <= 320 ? $key : null;
    }
}
