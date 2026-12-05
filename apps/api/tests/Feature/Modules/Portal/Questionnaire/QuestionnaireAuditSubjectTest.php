<?php

declare(strict_types=1);

use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

uses(TestCase::class);

/*
 * `audit_logs.subject_type` is varchar(64) and holds `getMorphClass()`. SQLite does not enforce the length, PostgreSQL does (this was found by
 * the PostgreSQL run: a comment's audit row was refused). So the length is pinned here for every model of the questionnaire, on any database.
 */

it('every questionnaire model has an audit subject type of at most 64 characters', function (): void {
    $files = glob(app_path('Modules/Portal/Questionnaire/Models/*.php')) ?: [];
    expect(count($files))->toBeGreaterThanOrEqual(7);
    foreach ($files as $file) {
        $class = 'App\\Modules\\Portal\\Questionnaire\\Models\\'.basename($file, '.php');
        $model = new $class;
        expect($model)->toBeInstanceOf(Model::class);
        assert($model instanceof Model);
        expect(strlen($model->getMorphClass()))->toBeLessThanOrEqual(64, $class);
    }
    expect((new BrandQuestionnaireComment)->getMorphClass())->toBe('questionnaire_comment');
});
