<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl42WalkSeeder;
use Database\Seeders\Pl6x2WalkSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * PL-6X.2: builds the walk world (the PL-6X.1 walk plus Team, Files and requests) on a THROWAWAY local database and sets the password given as the
 * argument on every walk agency account. The password is never written to a file, a log or the output. Prints the table of sign-ins.
 *
 *     php artisan walk:seed-pl6x2 {password}
 */
final class SeedWalkPl6x2 extends Command
{
    protected $signature = 'walk:seed-pl6x2 {password : The password for every walk agency and creator account (at least 12 characters)}';

    protected $description = 'Build the PL-6X.2 walk data on a throwaway local database and print who signs in how.';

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
        Pl6x2WalkSeeder::$password = $password;
        try {
            $this->call('db:seed', ['--class' => Pl6x2WalkSeeder::class, '--force' => true]);
        } finally {
            Pl6x2WalkSeeder::$password = null;
        }
        $this->table(['Who', 'Role', 'Signs in at', 'How'], self::signIns());

        return self::SUCCESS;
    }

    /** @return list<array{string, string, string, string}> */
    public static function signIns(): array
    {
        $a = Pl32WalkSeeder::DOMAIN;

        return [
            ['Ada Admin (agency A)', 'agency admin', 'main app', "admin{$a} and the password you gave"],
            ['Max Manager (agency A)', 'agency manager', 'main app', "manager{$a} and the password you gave"],
            ['Sam Staff (agency A)', 'agency staff (sees requests, cannot ask or withdraw)', 'main app', "staff{$a} and the password you gave"],
            ['Bea Admin (agency B)', 'agency admin of the other agency', 'main app', 'admin'.Pl32WalkSeeder::DOMAIN_B.' and the password you gave'],
            ['Emil, Hana, Filip, Nora', 'creators', 'main app', "emil{$a}, hana{$a}, filip{$a}, nora{$a} and the password you gave"],
            ['Anna Client', 'client, Bolt Food (half answered, two files, two requests, kick-off link)', 'portal', Pl42WalkSeeder::ANNA.': the code arrives in the mail catcher'],
            ['Ben Client', 'client, Bolt Food', 'portal', Pl42WalkSeeder::BEN.': the code arrives in the mail catcher'],
            ['Dora Client', 'client, Bolt Snacks (unsent questionnaire, no kick-off link, one colleague)', 'portal', Pl42WalkSeeder::DORA.': the code arrives in the mail catcher'],
            ['Added Colleague', 'client, Bolt Snacks, added by Dora', 'portal', Pl6x2WalkSeeder::COLLEAGUE.': the code arrives in the mail catcher'],
            ['Ines Client', 'client of the other agency (questionnaire submitted)', 'portal', Pl42WalkSeeder::INES.': the code arrives in the mail catcher'],
            ['Quiet Brand', 'a brand nobody is invited to yet', 'agency Client access', 'add a person there and watch the invitation arrive'],
        ];
    }
}
