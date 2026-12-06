<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Database\Seeders\Support\StagingOnboardingSeed;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PL-6X.1 ruling 13: removes what `staging:seed-onboarding` made, and ONLY that: everything that belongs to the seed's own agency (found by
 * its fixed slug), the creators that were made for it and the people of that agency. The objects in the store go first (an unfinished
 * upload is aborted); if the store cannot be reached nothing is deleted. Rows are removed table by table in passes until the foreign keys
 * let go. Refuses production; refuses local unless `--force-local`. `--yes` skips the question.
 */
final class CleanStagingOnboarding extends Command
{
    protected $signature = 'staging:clean-onboarding {--yes : Do not ask} {--force-local : Allow the local environment}';

    protected $description = 'Remove the staging onboarding data made by staging:seed-onboarding (and nothing else).';

    /** @var list<array{0: string, 1: string, 2: string, 3: bool}> child table, column, parent table, column may be null */
    private array $links = [];

    public function handle(FootageStorage $store): int
    {
        $refusal = StagingGuard::refusal((bool) $this->option('force-local'));
        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }
        $agencyId = DB::table('agencies')->where('slug', StagingOnboardingSeed::AGENCY_SLUG)->value('id');
        if ($agencyId === null) {
            $this->info('Nothing to remove: the staging onboarding agency is not there.');

            return self::SUCCESS;
        }
        if (! $this->option('yes') && ! $this->confirm('Remove the staging onboarding agency and everything that belongs to it?')) {
            return self::FAILURE;
        }

        $failed = 0;
        $keys = [
            ...DB::table('footage_clips')->where('agency_id', $agencyId)->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('footage_extras')->where('agency_id', $agencyId)->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('brand_questionnaire_uploads')->where('agency_id', $agencyId)->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('client_file_uploads')->where('agency_id', $agencyId)->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('brand_client_files')->join('brand_files', 'brand_files.id', '=', 'brand_client_files.brand_file_id')
                ->where('brand_client_files.agency_id', $agencyId)->get(['brand_files.storage_key as object_key', DB::raw('NULL as s3_upload_id')])->all(),
            ...DB::table('brand_questionnaire_files')->join('brand_files', 'brand_files.id', '=', 'brand_questionnaire_files.brand_file_id')
                ->where('brand_questionnaire_files.agency_id', $agencyId)->get(['brand_files.storage_key as object_key', DB::raw('NULL as s3_upload_id')])->all(),
        ];
        foreach ($keys as $row) {
            try {
                if ($row->s3_upload_id !== null) {
                    $store->abort($row->object_key, $row->s3_upload_id);
                }
                $store->delete($row->object_key);
            } catch (FootageStorageFailed) {
                $failed++;
            }
        }
        if ($failed > 0) {
            $this->error("{$failed} object(s) could not be removed from the store; nothing was deleted from the database. Is the store reachable?");

            return self::FAILURE;
        }

        $creatorIds = DB::table('agency_creator_relations')->where('agency_id', $agencyId)->pluck('creator_id')->all();
        $creatorUserIds = $creatorIds === [] ? [] : DB::table('creators')->whereIn('id', $creatorIds)->pluck('user_id')->all();
        $memberUserIds = DB::table('agency_users')->where('agency_id', $agencyId)->pluck('user_id')->all();

        $owned = $this->ownedRows((int) $agencyId, ['creators' => array_values(array_map('intval', $creatorIds)), 'users' => array_values(array_map('intval', array_unique(array_merge($creatorUserIds, $memberUserIds))))]);
        DB::transaction(function () use ($owned, $agencyId): void {
            // Passes: a table whose rows are still pointed at by another table's rows waits for the next pass.
            $left = $owned;
            $why = [];
            for ($pass = 0; $pass < 60 && $left !== []; $pass++) {
                $next = [];
                foreach ($left as $table => $ids) {
                    foreach (array_chunk($ids, 400) as $chunk) {
                        try {
                            DB::transaction(fn () => DB::table($table)->whereIn('id', $chunk)->delete());
                        } catch (QueryException $e) {
                            $why[$table] = strtok($e->getPrevious()?->getMessage() ?? 'query failed', "\n");
                            foreach ($chunk as $id) {
                                $next[$table][] = $id;
                            }
                        }
                    }
                }
                if ($next === $left) {
                    // No progress: two tables may point at each other (a slot at its current clip, a clip at its slot). Cut the nullable
                    // links between the rows that are stuck, then try again; if there is nothing to cut, give up and say why.
                    if ($this->cutLinks($left) === 0) {
                        break;
                    }
                }
                $left = $next;
            }
            if ($left !== []) {
                throw new \RuntimeException('Could not remove rows of: '.implode(', ', array_keys($left)).'. First refusal per table: '.json_encode($why));
            }
            DB::table('agencies')->where('id', $agencyId)->delete();
        });

        $this->info('Removed the staging onboarding data.');

        return self::SUCCESS;
    }

    /**
     * Set to null the nullable links from stuck rows to stuck rows, so a cycle can be deleted. Returns how many values were cut.
     *
     * @param  array<string, list<int>>  $left
     */
    private function cutLinks(array $left): int
    {
        $cut = 0;
        foreach ($this->links as [$child, $col, $parent, $nullable]) {
            if (! $nullable || ! isset($left[$child], $left[$parent])) {
                continue;
            }
            foreach (array_chunk($left[$child], 400) as $chunk) {
                $cut += DB::table($child)->whereIn('id', $chunk)->whereNotNull($col)->update([$col => null]);
            }
        }

        return $cut;
    }

    /**
     * The ids of every row that belongs to the agency: rows with its `agency_id`, and rows that point (by a single-column foreign key to `id`)
     * at such a row, found again and again until nothing new appears. Tables without an `id` column are skipped.
     *
     * @param  array<string, list<int>>  $seeds  rows that are owned by name (the people and creators made for the agency)
     * @return array<string, list<int>>
     */
    private function ownedRows(int $agencyId, array $seeds): array
    {
        $tables = array_map(static fn (array $t): string => (string) $t['name'], Schema::getTables());
        $tables = array_values(array_filter($tables, static fn (string $t): bool => $t !== 'agencies' && Schema::hasColumn($t, 'id')));
        $owned = array_filter($seeds, static fn (array $ids): bool => $ids !== []);
        foreach ($tables as $t) {
            if (Schema::hasColumn($t, 'agency_id')) {
                $ids = DB::table($t)->where('agency_id', $agencyId)->pluck('id')->map(static fn ($v): int => (int) $v)->all();
                if ($ids !== []) {
                    $owned[$t] = array_values(array_unique(array_merge($owned[$t] ?? [], $ids)));
                }
            }
        }
        $fks = [];
        $this->links = [];
        foreach ($tables as $t) {
            $nullable = [];
            foreach (Schema::getColumns($t) as $c) {
                $nullable[(string) $c['name']] = (bool) $c['nullable'];
            }
            foreach (Schema::getForeignKeys($t) as $fk) {
                if (count($fk['columns']) === 1 && $fk['foreign_columns'] === ['id'] && in_array($fk['foreign_table'], $tables, true)) {
                    $fks[] = [$t, $fk['columns'][0], $fk['foreign_table']];
                    $this->links[] = [$t, $fk['columns'][0], $fk['foreign_table'], $nullable[$fk['columns'][0]] ?? false];
                }
            }
        }
        do {
            $grew = false;
            foreach ($fks as [$child, $col, $parent]) {
                if (! isset($owned[$parent])) {
                    continue;
                }
                foreach (array_chunk($owned[$parent], 400) as $chunk) {
                    $ids = DB::table($child)->whereIn($col, $chunk)->pluck('id')->map(static fn ($v): int => (int) $v)->all();
                    $new = array_values(array_diff($ids, $owned[$child] ?? []));
                    if ($new !== []) {
                        $owned[$child] = array_merge($owned[$child] ?? [], $new);
                        $grew = true;
                    }
                }
            }
        } while ($grew);

        return $owned;
    }
}
