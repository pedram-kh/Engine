<?php

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class);

/** PL-5.1 S2 (ruling 17): every read of what the client decided goes through ONE reader, `ClientAnswers`. */
function p51Files(): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && $f->getExtension() === 'php') {
            $out[$f->getPathname()] = (string) file_get_contents($f->getPathname());
        }
    }

    return $out;
}

it('S2: nothing but the reader, the three decision writers, the models and the factories queries a decision table', function (): void {
    $allowed = [
        'Strategy/Services/ClientAnswers.php',
        'Strategy/Services/ConceptDecisionService.php',
        'Strategy/Services/WaveCreatorDecisionService.php',
        'Strategy/Services/ScriptDecisionService.php',
        'Strategy/Models/',
        'Strategy/Database/Factories/',
        'Erasure/',
    ];
    $bad = [];
    foreach (p51Files() as $path => $src) {
        $rel = str_replace(app_path('Modules').'/', '', $path);
        foreach ($allowed as $a) {
            if (str_starts_with($rel, $a)) {
                continue 2;
            }
        }
        if (preg_match('/Wave(Concept|Creator|Script)Decision::(query|where|create|find|whereIn|on)\b/', $src) === 1
            || preg_match('/(->|::)decisions\(\)|with\(\[[^\]]*[\'"]decisions[\'"]/', $src) === 1) {
            $bad[] = $rel;
        }
    }
    expect($bad)->toBe([], 'these files read a decision table without the reader');
});

it('S2: the writers that stay (until S5) only create rows; they never read a decision table themselves', function (): void {
    foreach (['ConceptDecisionService', 'WaveCreatorDecisionService', 'ScriptDecisionService'] as $name) {
        $src = (string) file_get_contents(app_path("Modules/Strategy/Services/{$name}.php"));
        expect(preg_match('/Wave(Concept|Creator|Script)Decision::query\(\)\s*->(where|whereIn|orderBy|first|get)\b/', $src))->toBe(0, "{$name} reads a decision table");
    }
});

it('S2: the thirteen files that read decisions today call the reader', function (): void {
    $files = [
        'Strategy/Services/ConceptService.php', 'Portal/Services/SharedWaveView.php', 'Strategy/Services/ConceptDecisionService.php',
        'Strategy/Services/WaveCreatorService.php', 'Strategy/Services/ScriptVersionRules.php', 'Strategy/Services/WaveScriptStepState.php',
        'Strategy/Services/ScriptImages.php', 'Strategy/Services/WaveCreatorBoardRules.php', 'Strategy/Services/WaveCreatorStepState.php',
        'Strategy/Services/WaveCreatorDecisionService.php', 'Strategy/Http/Resources/ScriptVersionPresenter.php',
        'Strategy/Http/Resources/WaveCreatorPresenter.php',
    ];
    foreach ($files as $f) {
        expect(str_contains((string) file_get_contents(app_path("Modules/{$f}")), 'ClientAnswers::'))->toBeTrue("{$f} does not call the reader");
    }
    // The thirteenth: the concept presenter reads the relation the reader filled (`latestDecision`), never a table.
    expect((string) file_get_contents(app_path('Modules/Strategy/Http/Resources/ConceptPresenter.php')))->toContain('latestDecision');
});

it('S2: the creator purge in the reader is called only from WaveCreatorService (inside its guarded transaction)', function (): void {
    $callers = [];
    foreach (p51Files() as $path => $src) {
        if (str_contains($src, 'ClientAnswers::creatorPurge')) {
            $callers[] = basename($path);
        }
    }
    expect($callers)->toBe(['WaveCreatorService.php']);
});
