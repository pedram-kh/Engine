<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\Pl32WalkSeeder;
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
    protected $signature = 'walk:seed-pl6x2 {password : The password for every walk agency and creator account (at least 12 characters)} {--addresses= : Write the table of sign-ins (no password) to this file}';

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
        $rows = self::rows();
        $this->table(['Who', 'Role', 'Signs in at', 'How'], array_map(static fn (array $r): array => [$r['who'], $r['role'], $r['app'], $r['how']], $rows));
        $path = (string) $this->option('addresses');
        if ($path !== '') {
            file_put_contents($path, self::addressesText($db, $rows));
            $this->line('Written: '.$path.' (no password in it).');
        }

        return self::SUCCESS;
    }

    /**
     * PL-6X.2 B4: every PERSON of the walk, read from the database (so none is forgotten): agency and platform users, creators, every client person
     * with the portal link of their brand, and every brand that has a portal and nobody yet. No password anywhere: agency and creator accounts use
     * the one the operator typed; client people get a code in the mail catcher.
     *
     * @return list<array{who: string, role: string, app: string, how: string, link: string}>
     */
    public static function rows(): array
    {
        $out = [];
        $users = DB::table('users')
            ->leftJoin('agency_users', 'agency_users.user_id', '=', 'users.id')
            ->where(static fn ($q) => $q->where('users.email', 'like', '%'.Pl32WalkSeeder::DOMAIN)->orWhere('users.email', 'like', '%'.Pl32WalkSeeder::DOMAIN_B))
            ->orderBy('users.id')->get(['users.name', 'users.email', 'users.type', 'agency_users.role']);
        foreach ($users as $u) {
            $isB = str_ends_with((string) $u->email, Pl32WalkSeeder::DOMAIN_B);
            $kind = (string) $u->type;
            $role = match (true) {
                $kind === 'creator' => 'creator',
                $kind === 'platform_admin' => 'platform admin',
                default => 'agency '.str_replace('agency_', '', (string) ($u->role ?? $kind)).($isB ? ' (the other agency)' : ''),
            };
            $app = match ($kind) {
                'platform_admin' => 'admin app',
                default => 'main app',
            };
            $out[] = ['who' => (string) $u->name, 'role' => $role, 'app' => $app, 'how' => $u->email.' and the password you gave', 'link' => ''];
        }
        $base = rtrim((string) (config('portal.url') ?: 'http://127.0.0.1:5175'), '/');
        $link = static fn (?string $key): string => $key === null ? '' : $base.'/b/'.$key;
        $brands = DB::table('brands')->leftJoin('brand_portals', 'brand_portals.brand_id', '=', 'brands.id')->orderBy('brands.id')->get(['brands.id', 'brands.name', 'brand_portals.public_key']);
        foreach ($brands as $b) {
            $people = DB::table('client_people')->where('brand_id', $b->id)->whereNull('removed_at')->orderBy('id')->get(['name', 'email']);
            foreach ($people as $p) {
                $out[] = ['who' => (string) $p->name, 'role' => 'client, '.$b->name, 'app' => 'portal', 'how' => $p->email.': the code arrives in the mail catcher', 'link' => $link($b->public_key)];
            }
            if ($people->isEmpty() && $b->public_key !== null) {
                $out[] = ['who' => '(nobody yet) '.$b->name, 'role' => 'a brand nobody is invited to', 'app' => 'agency Client access', 'how' => 'add a person there and watch the invitation arrive', 'link' => $link($b->public_key)];
            }
        }

        return $out;
    }

    /** @param list<array{who: string, role: string, app: string, how: string, link: string}> $rows */
    public static function addressesText(string $db, array $rows): string
    {
        $text = "DATABASE: {$db}\n";
        foreach ($rows as $r) {
            $text .= sprintf("%s | %s | %s | %s%s\n", $r['who'], $r['role'], $r['app'], $r['how'], $r['link'] === '' ? '' : ' | '.$r['link']);
        }

        return $text;
    }
}
