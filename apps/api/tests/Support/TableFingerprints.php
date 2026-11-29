<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A hash of every row of every table, in a stable order: "nothing was written" as one comparison. */
final class TableFingerprints
{
    /** @return array<string, string> table => md5 of every row */
    public static function all(): array
    {
        $out = [];
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            $rows = DB::table($name)->get()->map(fn ($r): string => json_encode($r, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $out[$name] = md5(json_encode($rows, JSON_THROW_ON_ERROR));
        }
        ksort($out);

        return $out;
    }
}
