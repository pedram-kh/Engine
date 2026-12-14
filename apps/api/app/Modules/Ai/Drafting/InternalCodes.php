<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

/**
 * Codes of ours in a text for people (PL-9.1 walk, fix F6: a matrix reason ended "… so U2 leads"). The model gets short marks in place of ids
 * (P1, U2) and is told to name a USP by its title and a persona by its name. This is the check that it did: a mark, or a USP or persona named
 * by its number or its place in the list, is found in any draft.
 *
 * A brand may really sell a "P2". What stands in the texts that were SENT is the brand's own ({@see self::own()}) and is never called a code.
 */
final class InternalCodes
{
    /** The keys of the data block that hold our own marks, not somebody's words. */
    private const MARK_KEYS = ['persona', 'usp', 'cells_to_fill', 'concept', 'place'];

    /** A place in a list of ours: there are never more than twelve of anything. "Persona 35 to 50" is an age, "P20" a product. */
    private const PLACE = '(?:1[0-2]|[1-9])';

    private const CODE = '~(?<![\p{L}\p{N}_\-])(?:'
        .'[UP]-?'.self::PLACE                                                                 // U2, P-1
        .'|(?i:usps?|personas?)[ _\-]?(?:(?i:no\.?|number)[ ]?|#)?'.self::PLACE                    // USP 2, persona #1, usp_3
        .'|(?i:first|second|third|fourth|fifth|sixth|last)[ ](?i:usp|persona)'                    // the second USP
        .')(?![\p{L}\p{N}_])~u';

    /** @return list<string> the codes in a text, in capitals */
    public static function in(?string $text): array
    {
        preg_match_all(self::CODE, (string) $text, $found);

        return array_values(array_unique(array_map(mb_strtoupper(...), $found[0])));
    }

    /**
     * The codes that stand in the brand's own words.
     *
     * @param  array<int|string, mixed>  $data  the data block, before it is written down
     * @return list<string>
     */
    public static function own(array $data): array
    {
        $own = [];
        foreach ($data as $key => $value) {
            if (in_array($key, self::MARK_KEYS, true)) {
                continue;
            }
            $own = [...$own, ...(is_array($value) ? self::own($value) : (is_string($value) ? self::in($value) : []))];
        }

        return array_values(array_unique($own));
    }
}
