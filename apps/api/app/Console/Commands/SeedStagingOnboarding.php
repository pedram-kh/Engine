<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\Support\StagingOnboardingSeed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Throwable;

/**
 * PL-6X.1 ruling 13: builds the staging world for the onboarding questionnaire and the creator extras (see {@see StagingOnboardingSeed}).
 *
 *     php artisan staging:seed-onboarding --mailbox='<local>+{slug}@<domain>' [--password=<value>] [--switch-flags-on] [--force-local]
 *
 * The mailbox pattern holds `{slug}` once; every person the seed makes gets the address with its own short slug, so every mail reaches the
 * operator. The password is given with `--password` or typed at the prompt (hidden); there is NO default for either, and neither is written
 * to a file, a log or the output. Refuses production; refuses local unless `--force-local`.
 */
final class SeedStagingOnboarding extends Command
{
    protected $signature = 'staging:seed-onboarding {--mailbox= : An address that holds the word slug in curly braces once, for example team+(slug in braces)@your-domain.example} {--password= : The password for every account (or you are asked)} {--switch-flags-on : Switch the flags the seed needs ON (otherwise they must already be on)} {--force-local : Allow the local environment}';

    protected $description = 'Build the staging questionnaire and creator-extras data with the operator\'s mailbox pattern and password.';

    public function handle(): int
    {
        $refusal = StagingGuard::refusal((bool) $this->option('force-local'));
        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }
        if (! StagingOnboardingSeed::available()) {
            $this->error('The model factories need Faker, which is not installed here (a production-style install leaves it out). Install the development packages on this machine for this command.');

            return self::FAILURE;
        }

        $pattern = trim((string) ($this->option('mailbox') ?? ''));
        if ($pattern === '' && $this->input->isInteractive()) {
            $pattern = trim((string) $this->ask('Mailbox pattern (with {slug} in it, e.g. team+{slug}@your-domain.example)'));
        }
        $problem = self::patternProblem($pattern);
        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? '');
        if ($password === '' && $this->input->isInteractive()) {
            $password = (string) $this->secret('Password for every account (at least 12 characters)');
        }
        if (mb_strlen($password) < 12) {
            $this->error('A password of at least 12 characters is needed (give --password, or run this in a terminal and type it).');

            return self::FAILURE;
        }

        $off = array_values(array_filter(StagingOnboardingSeed::FLAGS, static fn (string $f): bool => ! Feature::active($f)));
        if ($off !== [] && ! $this->option('switch-flags-on')) {
            $this->error('These flags are off: '.implode(', ', $off).'. Switch them on in the admin Feature-flags page, or run again with --switch-flags-on.');

            return self::FAILURE;
        }

        $email = static fn (string $slug): string => str_replace('{slug}', $slug, $pattern);
        try {
            $lines = (new StagingOnboardingSeed($email, $password, (bool) $this->option('switch-flags-on')))->run();
        } catch (Throwable $e) {
            $this->error('The seed stopped: '.$e->getMessage().' Remove what it made with staging:clean-onboarding before trying again.');

            return self::FAILURE;
        }
        foreach ($lines as $line) {
            $this->line($line);
        }
        $this->info('Done. '.DB::table('users')->where('email', 'like', str_replace('{slug}', '%', $pattern))->count().' accounts use your mailbox pattern.');

        return self::SUCCESS;
    }

    /** Why a pattern is no good, or null. */
    public static function patternProblem(string $pattern): ?string
    {
        if ($pattern === '' || substr_count($pattern, '{slug}') !== 1) {
            return 'The mailbox pattern must hold {slug} exactly once, e.g. team+{slug}@your-domain.example';
        }
        foreach (['agency-admin', 'client-submitted-2', 'creator-extras-30'] as $slug) {
            $address = str_replace('{slug}', $slug, $pattern);
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || mb_strlen($address) > 190) {
                return 'The mailbox pattern does not make a valid address.';
            }
        }

        return null;
    }
}
