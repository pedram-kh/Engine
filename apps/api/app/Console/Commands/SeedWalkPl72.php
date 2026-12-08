<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Agencies\Enums\AgencyRole;
use Database\Seeders\Pl71WalkSeeder;
use Database\Seeders\Pl72WalkSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PL-7.2 walk: builds {@see Pl72WalkSeeder} (on top of the PL-7.1 walk) on a throwaway local database and prints who signs in how.
 * The password is an argument for this one run and is never written anywhere; the addresses file has no password in it.
 */
final class SeedWalkPl72 extends Command
{
    protected $signature = 'walk:seed-pl72 {password : The password for every walk agency, editor and creator account (at least 12 characters)} {--addresses= : Write the table of sign-ins (no password) to this file}';

    protected $description = 'Build the PL-7.2 walk data on a throwaway local database and print who signs in how.';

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
        Pl72WalkSeeder::$password = $password;
        try {
            $this->call('db:seed', ['--class' => Pl72WalkSeeder::class, '--force' => true]);
        } finally {
            Pl72WalkSeeder::$password = null;
        }
        // Walk fix B5: the typed password goes on EVERY account of this throwaway database, including an account a factory made
        // on its own (which kept the factory's built-in password). Only the count is printed, never the password.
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
            file_put_contents($path, SeedWalkPl6x2::addressesText($db, $rows));
            $this->line('Written: '.$path.' (no password in it).');
        }

        return self::SUCCESS;
    }
}
