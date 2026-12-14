<?php

declare(strict_types=1);

namespace App\Modules\Ai\Console;

use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use Illuminate\Console\Command;

/**
 * PL-9.1 (plan §9): `php artisan ai:prune`, daily. Deletes the text of a draft 90 days after it was decided, or 90 days after it was written
 * when nobody decided (it then reads `expired`). Deletes a run's line, and its drafts with it, after 24 months. An accepted text is the
 * agency's own by then and stays where it was put. Safe to run by hand: `--dry-run`.
 */
final class PruneAiTexts extends Command
{
    public const TEXT_DAYS = 90;

    public const RUN_MONTHS = 24;

    protected $signature = 'ai:prune {--dry-run : Count what would be deleted; change nothing}';

    protected $description = 'Delete the text of old AI drafts (90 days) and old AI run lines (24 months).';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $textBefore = now()->subDays(self::TEXT_DAYS);

        $waiting = AiDraft::query()->withoutGlobalScopes()->where('state', AiDraftState::Proposed->value)->where('created_at', '<', $textBefore);
        $decided = AiDraft::query()->withoutGlobalScopes()->whereNotNull('content')->where('state', '!=', AiDraftState::Proposed->value)->where('decided_at', '<', $textBefore);
        $runs = AiRun::query()->withoutGlobalScopes()->whereNotIn('state', AiRunState::going())->where('asked_at', '<', now()->subMonths(self::RUN_MONTHS));

        $counts = [
            'expired' => $dry ? $waiting->count() : $waiting->update(['state' => AiDraftState::Expired->value, 'content' => null, 'checks' => null, 'decided_at' => now()]),
            'texts' => $dry ? $decided->count() : $decided->update(['content' => null, 'checks' => null]),
            'runs' => $dry ? $runs->count() : $runs->delete(),
        ];
        $this->info("AI drafts expired: {$counts['expired']}, texts deleted: {$counts['texts']}, run lines deleted: {$counts['runs']}".($dry ? ' (dry run).' : '.'));

        return self::SUCCESS;
    }
}
