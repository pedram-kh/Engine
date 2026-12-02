<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 C7: what a client-activity notification SHOWS, built when the row is read from the ids stored on it (never from stored text):
 * who (the client person's name today, or a plain fallback), what (the answer status or a comment), which item (a concept's title, a
 * creator's name, a script as "<creator>'s Script n", a section key) and where (wave and market names; for a comment the hook or the
 * line). It never reads, stores or returns the words a client wrote (a comment or a reason): only names and titles of the agency's
 * own items. The web turns these primitives into a sentence in the reader's language.
 */
final class ClientActivityDisplay
{
    /**
     * @param  array<string, mixed>  $data  the ids and codes stored on the notification
     * @return array<string, mixed>
     */
    public static function for(string $type, array $data): array
    {
        $kind = (string) ($data['subject'] ?? 'creator');
        [$title, $creatorName] = self::item($kind, isset($data['item']) ? (string) $data['item'] : null);

        return [
            'who' => self::who($data['person'] ?? null),
            'kind' => $kind,
            'title' => $title,
            'creator' => $creatorName,
            'wave' => self::name('waves', $data['wave_ulid'] ?? null),
            'market' => self::name('wave_markets', $data['market'] ?? null),
            'part' => self::part($data),
            'status' => isset($data['status']) ? (string) $data['status'] : null,
            'is_reply' => (bool) ($data['is_reply'] ?? false),
        ];
    }

    private static function who(mixed $ulid): ?string
    {
        $name = is_string($ulid) && $ulid !== '' ? DB::table('client_people')->where('ulid', $ulid)->value('name') : null;

        return $name === null ? null : (string) $name;
    }

    private static function name(string $table, mixed $ulid): ?string
    {
        $name = is_string($ulid) && $ulid !== '' ? DB::table($table)->where('ulid', $ulid)->value('name') : null;

        return $name === null ? null : (string) $name;
    }

    /** @return array{0: string|null, 1: string|null} the item's title, and for a script or a creator the creator's name */
    private static function item(string $kind, ?string $ref): array
    {
        if ($ref === null || $ref === '') {
            return [null, null];
        }
        if ($kind === 'concept') {
            $t = DB::table('wave_concepts')->where('ulid', $ref)->value('title');

            return [$t === null ? null : (string) $t, null];
        }
        if ($kind === 'creator') {
            $n = self::creatorName(DB::table('wave_creators')->where('ulid', $ref)->value('creator_id'));

            return [$n, $n];
        }
        if ($kind === 'script') {
            $number = DB::table('wave_scripts')->where('ulid', $ref)->value('number');
            if ($number === null) {
                return [null, null];
            }

            return [(string) $number, self::creatorName(DB::table('wave_scripts')->where('ulid', $ref)->value('creator_id'))];
        }

        return [$ref, null]; // a section: its key; the web names it
    }

    private static function creatorName(mixed $creatorId): ?string
    {
        $n = $creatorId === null ? null : DB::table('creators')->where('id', $creatorId)->value('display_name');

        return $n === null ? null : (string) $n;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{kind: string, number: int|null}|null
     */
    private static function part(array $data): ?array
    {
        $ref = $data['block_ref'] ?? null;
        $kind = (string) ($data['block_kind'] ?? '');
        if (is_string($ref) && $ref !== '' && in_array($kind, ['hook', 'line'], true)) {
            $pos = DB::table($kind === 'hook' ? 'wave_script_hooks' : 'wave_script_lines')->where('ulid', $ref)->value('position');

            // A hook is lettered from its 1-based position; a line shows the number the editor shows (the hook is line 1, so the first line is 2).
            return ['kind' => $kind, 'number' => $pos === null ? null : ($kind === 'line' ? ScriptCodes::lineNumber((int) $pos) : (int) $pos)];
        }
        if (($data['picture_kind'] ?? null) !== null || ($data['anchor'] ?? null) === 'picture') {
            return ['kind' => 'picture', 'number' => null];
        }

        return null;
    }
}
