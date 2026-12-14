<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Agencies\Enums\AgencyRole;
use Database\Seeders\Pl71WalkSeeder;
use Database\Seeders\Pl8WalkSeeder;
use Database\Seeders\Pl91WalkSeeder;
use Database\Seeders\Pl92WalkSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PL-8 walk: builds {@see Pl8WalkSeeder} (on top of the PL-7.3 walk) on a throwaway local database and prints who signs in how.
 * The password is an argument for this one run and is never written anywhere; the addresses file has no password in it.
 */
final class SeedWalkPl8 extends Command
{
    protected $signature = 'walk:seed-pl8 {password : The password for every walk agency, editor and creator account (at least 12 characters)} {--addresses= : Write the table of sign-ins (no password) to this file} {--without-batch : Build everything but the sent batch (the agency browser spec sends it)} {--progress-wave : With --without-batch: also "Progress Wave", in the agency\'s first review (the Progress browser spec)} {--walk-states : Also build the walk states a to r of Pedram\'s walk (never used by the browser specs)} {--ai-waves : Also build the brand "Oatvane" with the AI drafts\' five waves (PL-9.1); sets no spending limit} {--ai-scripts : With --ai-waves: also Oatvane\'s waves Oat 7 to Oat 12 for the AI drafts of concepts, scripts and translations (PL-9.2)}';

    protected $description = 'Build the PL-8 walk data on a throwaway local database and print who signs in how.';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Only in the local and testing environments.');

            return self::FAILURE;
        }
        $db = DB::connection()->getDatabaseName();
        if (in_array($db, ['catalyst', 'catalyst_demo'], true)) {
            $this->error('Never on the databases named "catalyst" or "catalyst_demo".');

            return self::FAILURE;
        }
        $password = (string) $this->argument('password');
        if (mb_strlen($password) < 12) {
            $this->error('The password needs at least 12 characters.');

            return self::FAILURE;
        }
        $this->line("Database: {$db}");
        Pl8WalkSeeder::$password = $password;
        Pl8WalkSeeder::$withoutBatch = (bool) $this->option('without-batch');
        Pl8WalkSeeder::$walkStates = (bool) $this->option('walk-states');
        Pl8WalkSeeder::$progressWave = (bool) $this->option('progress-wave');
        try {
            $this->call('db:seed', ['--class' => Pl8WalkSeeder::class, '--force' => true]);
        } finally {
            Pl8WalkSeeder::$password = null;
            Pl8WalkSeeder::$withoutBatch = false;
            Pl8WalkSeeder::$walkStates = false;
            Pl8WalkSeeder::$progressWave = false;
        }
        if ($this->option('ai-waves')) {
            $this->call('db:seed', ['--class' => Pl91WalkSeeder::class, '--force' => true]);
            if ($this->option('ai-scripts')) {
                $this->call('db:seed', ['--class' => Pl92WalkSeeder::class, '--force' => true]);
            }
        }
        // As in the PL-7.3 walk: the typed password goes on every account of this throwaway database. Only the count is printed.
        $all = DB::table('users')->update(['password' => Hash::make($password)]);
        $this->line("The password you gave is set on all {$all} accounts of {$db}.");
        $rows = SeedWalkPl6x2::rows();
        $people = DB::table('users')->join('agency_users', 'agency_users.user_id', '=', 'users.id')->join('agencies', 'agencies.id', '=', 'agency_users.agency_id')
            ->whereIn('users.email', Pl71WalkSeeder::PEOPLE)->orderBy('users.id')->get(['users.name', 'users.email', 'agencies.name as agency', 'agency_users.role']);
        $at = count(array_filter($rows, static fn (array $r): bool => $r['app'] !== 'portal' && $r['app'] !== 'agency Client access'));
        $extra = [];
        foreach ($people as $e) {
            $role = $e->role === AgencyRole::AgencyAdmin->value ? 'agency admin (the second one)' : 'agency editor';
            $extra[] = ['who' => (string) $e->name, 'role' => $role.', '.$e->agency, 'app' => 'main app', 'how' => $e->email.' and the password you gave', 'link' => ''];
        }
        array_splice($rows, $at, 0, $extra);
        $this->table(['Who', 'Role', 'Signs in at', 'How'], array_map(static fn (array $r): array => [$r['who'], $r['role'], $r['app'], $r['how']], $rows));
        $path = (string) $this->option('addresses');
        if ($path !== '') {
            $apps = "MAIN APP (agency, editors, creators): http://127.0.0.1:5173\nADMIN APP (platform admin): http://localhost:5174\n"
                ."PORTAL (brands): http://127.0.0.1:5175 (each brand's own address is at the end of its people's lines)\n"
                .'MAIL CATCHER (portal codes and every mail): '.(string) (getenv('PL8_WALK_MAIL_UI') ?: 'the mail catcher of this stack')."\n";
            file_put_contents($path, $apps.SeedWalkPl6x2::addressesText($db, $rows));
            $this->line('Written: '.$path.' (no password in it).');
        }

        return self::SUCCESS;
    }
}
