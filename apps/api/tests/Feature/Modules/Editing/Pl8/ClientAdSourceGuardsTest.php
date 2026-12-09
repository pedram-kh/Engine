<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 1 (plan §3.3, §3.1): two rules read from the source.
| 1. ONE reader of `editing_comments`: every query of the table goes through EditingCommentScope (the conversation, the viewer). The
|    Erasure registry names the table as data only. A second reader could forget the audience and leak a conversation.
| 2. The version pin (ClientAdVersionPinTest in the ClientAdBatchItem docblock): an item's `ad_version_id` is written once, at send, and
|    never updated, so the client keeps seeing exactly what was sent.
*/

/**
 * @return array<string, string> app-relative path => source
 */
function pl8AppSources(): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f instanceof SplFileInfo && $f->getExtension() === 'php') {
            $out[substr($f->getPathname(), strlen(base_path()) + 1)] = (string) file_get_contents($f->getPathname());
        }
    }
    ksort($out);

    return $out;
}

/** @return list<string> the files with a query of the comments table, by any of the ways a query is written */
function pl8CommentReaders(array $sources): array
{
    $patterns = [
        '/EditingComment::(query|where|whereIn|whereKey|find|findOrFail|first|all|count|withoutGlobalScopes|create|insert|upsert|update|destroy|with|select|on)\s*\(/',
        '/(table|from|join|leftJoin|rightJoin)\(\s*[\'"]editing_comments[\'"]/',
        '/(hasMany|hasOne|belongsTo|morphMany)\(\s*EditingComment::class/',
        '/(FROM|JOIN|UPDATE|INTO)\s+"?editing_comments"?/i',
    ];
    $found = [];
    foreach ($sources as $path => $src) {
        foreach ($patterns as $p) {
            if (preg_match($p, $src) === 1) {
                $found[] = $path;
                break;
            }
        }
    }

    return $found;
}

it('has ONE reader of editing_comments: EditingCommentScope (the Erasure registry names the table as data only)', function (): void {
    expect(pl8CommentReaders(pl8AppSources()))->toBe(['app/Modules/Editing/Services/EditingCommentScope.php']);
});

it('the reader guard is sensitive: a query written in any of four ways in another file is caught', function (): void {
    foreach ([
        "EditingComment::query()->where('x', 1)",
        "DB::table('editing_comments')->get()",
        'return $this->hasMany(EditingComment::class);',
        "DB::select('select * from editing_comments')",
    ] as $i => $line) {
        $sources = ['app/Modules/Editing/Services/EditingCommentScope.php' => 'EditingComment::query()', "app/Probe{$i}.php" => "<?php {$line}"];
        expect(pl8CommentReaders($sources))->toBe(['app/Modules/Editing/Services/EditingCommentScope.php', "app/Probe{$i}.php"], $line);
    }
});

/** @return list<string> files that could change an item's pinned version */
function pl8VersionPinWriters(array $sources): array
{
    $found = [];
    foreach ($sources as $path => $src) {
        if (! str_contains($src, 'ClientAdBatchItem') && ! str_contains($src, 'client_ad_batch_items')) {
            continue;
        }
        // An update of the column: in an update array, a forceFill, a property write or raw SQL.
        if (preg_match('/->update\(\s*\[[^\]]*[\'"]ad_version_id[\'"]/s', $src) === 1
            || preg_match('/->forceFill\(\s*\[[^\]]*[\'"]ad_version_id[\'"]/s', $src) === 1
            || preg_match('/->ad_version_id\s*=(?!=)/', $src) === 1
            || preg_match('/UPDATE\s+"?client_ad_batch_items"?\s+SET[^;]*ad_version_id/i', $src) === 1) {
            $found[] = $path;
        }
    }

    return $found;
}

it('ClientAdVersionPinTest: nothing in app/ ever changes a sent item\'s ad_version_id', function (): void {
    expect(pl8VersionPinWriters(pl8AppSources()))->toBe([]);
    $doc = (string) file_get_contents(base_path('app/Modules/Editing/Models/ClientAdBatchItem.php'));
    expect(str_contains($doc, 'ClientAdVersionPinTest'))->toBeTrue();
});

it('the version-pin guard is sensitive: each way of writing the column is caught', function (): void {
    foreach ([
        "ClientAdBatchItem::query()->whereKey(1)->update(['ad_version_id' => 2]);",
        "\$item = new ClientAdBatchItem; \$item->forceFill(['ad_version_id' => 2]);",
        'ClientAdBatchItem $item; $item->ad_version_id = 3;',
        "DB::statement('UPDATE client_ad_batch_items SET ad_version_id = 4');",
    ] as $i => $line) {
        expect(pl8VersionPinWriters(["app/Probe{$i}.php" => "<?php {$line}"]))->toBe(["app/Probe{$i}.php"], $line);
    }
    expect(pl8VersionPinWriters(['app/Probe.php' => '<?php ClientAdBatchItem $i; if ($i->ad_version_id === 3) {}']))->toBe([]);   // a read is fine
});
