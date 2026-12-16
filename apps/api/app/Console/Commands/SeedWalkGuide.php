<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\GuideWalkSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The picture user guide (`docs/user-guide/`): brings the guide's one invented example to the state the pictures of one step need
 * ({@see GuideWalkSeeder}), on a throwaway local database. The password is read from a file for this one run and set on every account
 * of that database; it is never printed or written anywhere. The ids file holds ids only (no password, no e-mail address).
 */
final class SeedWalkGuide extends Command
{
    protected $signature = 'walk:seed-guide {--password-file= : A file that holds the password for every account of this database (at least 12 characters)} {--until=batch : The step the example is brought to: onboarding, wave, strategy, shared, scripts, brief, job or batch} {--ids= : Write the ids the pictures need, as JSON, to this file}';

    protected $description = 'Bring the picture guide\'s invented example to the state of one step, on a throwaway local database.';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Only in the local and testing environments.');

            return self::FAILURE;
        }
        $db = (string) DB::connection()->getDatabaseName();
        if (in_array($db, ['catalyst', 'catalyst_demo'], true)) {
            $this->error('Never on the databases named "catalyst" or "catalyst_demo".');

            return self::FAILURE;
        }
        $file = (string) $this->option('password-file');
        $password = $file !== '' && is_readable($file) ? trim((string) file_get_contents($file)) : '';
        if (mb_strlen($password) < 12) {
            $this->error('A password file with at least 12 characters is needed (--password-file).');

            return self::FAILURE;
        }
        $until = (string) $this->option('until');
        if (! in_array($until, GuideWalkSeeder::STEPS, true)) {
            $this->error('--until is one of '.implode(', ', GuideWalkSeeder::STEPS).'.');

            return self::FAILURE;
        }
        $this->line("Database: {$db}");
        GuideWalkSeeder::$until = $until;
        try {
            $this->call('db:seed', ['--class' => GuideWalkSeeder::class, '--force' => true]);
        } finally {
            GuideWalkSeeder::$until = 'batch';
        }
        $all = DB::table('users')->update(['password' => Hash::make($password)]);
        $this->line("The password from the file is set on all {$all} accounts of {$db}.");
        $ids = (string) $this->option('ids');
        if ($ids !== '') {
            file_put_contents($ids, (string) json_encode(GuideWalkSeeder::ids(), JSON_PRETTY_PRINT));
            $this->line('Ids written.');
        }

        return self::SUCCESS;
    }
}
