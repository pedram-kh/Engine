<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientReplyRead;
use Illuminate\Support\Facades\DB;

/**
 * Staging walk, part 3 (C1, C14): what a client person has read of the agency's replies. The person is ALWAYS the signed-in one; reading
 * clears a reply for that person only, never for a colleague. A mark only moves forward: reading an older page later never makes a newer
 * reply unread, and two tabs at once end with the newest. Never written by the agency's preview (it has no person).
 */
final class ReplyReads
{
    /**
     * The newest reply this person has read, per thing. A thing with no entry was never read.
     *
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    public static function upTo(ClientPerson $person, string $subject, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return ClientReplyRead::query()->withoutGlobalScopes()->where('client_person_id', $person->id)->where('subject', $subject)
            ->whereIn('subject_key', $keys)->pluck('last_reply_id', 'subject_key')->map(static fn ($id): int => (int) $id)->all();
    }

    public static function mark(ClientPerson $person, string $subject, string $key, int $replyId): void
    {
        $now = now();
        // One statement each, so two requests at once cannot lose the newer mark: make the row if there is none, then move it forward.
        DB::table('client_reply_reads')->insertOrIgnore([
            'agency_id' => $person->agency_id, 'brand_id' => $person->brand_id, 'client_person_id' => $person->id,
            'subject' => $subject, 'subject_key' => $key, 'last_reply_id' => $replyId, 'read_at' => $now,
        ]);
        DB::table('client_reply_reads')->where('client_person_id', $person->id)->where('subject', $subject)->where('subject_key', $key)
            ->where('last_reply_id', '<', $replyId)->update(['last_reply_id' => $replyId, 'read_at' => $now]);
    }
}
