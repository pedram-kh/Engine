<?php

declare(strict_types=1);

namespace App\Modules\Portal\Console;

use App\Modules\Portal\Questionnaire\Services\QuestionnaireUploadSweeper;
use App\Modules\Portal\Services\ClientFileUploadSweeper;
use App\Modules\Strategy\Footage\FootageExtrasSweeper;
use Illuminate\Console\Command;

/**
 * PL-6X.1: `php artisan onboarding:sweep-uploads`. Closes abandoned and stuck uploads of Client files (portal questionnaire and PL-6X.2 Files page) and creator extra files,
 * and deletes the objects of closed ones. Safe to run on more than one server; `--dry-run` only counts.
 */
final class SweepOnboardingUploads extends Command
{
    protected $signature = 'onboarding:sweep-uploads {--dry-run : Count what would be done; change nothing} {--limit=200 : How many rows of each kind to look at}';

    protected $description = 'Close abandoned client-file and creator-extra uploads, and delete the objects of closed ones.';

    public function handle(QuestionnaireUploadSweeper $client, ClientFileUploadSweeper $files, FootageExtrasSweeper $extras): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));
        $c = $client->run($dry, $limit);
        $f = $files->run($dry, $limit);
        $e = $extras->run($dry, $limit);
        $this->line(sprintf('client files: abandoned %d, reopened %d, purged %d, purge failed %d', $c['abandoned'], $c['reopened'], $c['purged'], $c['purge_failed']));
        $this->line(sprintf('files page: abandoned %d, reopened %d, purged %d, purge failed %d', $f['abandoned'], $f['reopened'], $f['purged'], $f['purge_failed']));
        $this->line(sprintf('creator extras: abandoned %d, never started %d, reopened %d, purged %d, purge failed %d', $e['abandoned'], $e['never_started'], $e['reopened'], $e['purged'], $e['purge_failed']));

        return self::SUCCESS;
    }
}
