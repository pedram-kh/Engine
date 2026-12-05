<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Portal\Questionnaire\AnswerValue;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;

/**
 * PL-6X.1 ruling 2: progress counts REAL answers only. A section is "complete" when its required questions are answered; the optional ones
 * left empty are named as skipped (never counted as answered). A question that takes files counts as answered when it has a file or, when it
 * also takes text, a text answer.
 */
final class QuestionnaireProgress
{
    /**
     * @param  array<string, array<string, mixed>|list<array<string, mixed>>|null>  $values  stored value per question key
     * @param  array<string, int>  $fileCounts  files per question key
     * @return array{answered: int, total: int, required_total: int, required_answered: int, complete: bool, sections: list<array{key: string, answered: int, total: int, required_total: int, required_answered: int, complete: bool, skipped: list<string>}>}
     */
    public static function compute(array $values, array $fileCounts): array
    {
        /** @var array<string, array{key: string, answered: int, total: int, required_total: int, required_answered: int, complete: bool, skipped: list<string>}> $sections */
        $sections = [];
        foreach (QuestionnaireDefinition::SECTIONS as $s) {
            $sections[$s] = ['key' => $s, 'answered' => 0, 'total' => 0, 'required_total' => 0, 'required_answered' => 0, 'complete' => false, 'skipped' => []];
        }
        foreach (QuestionnaireDefinition::questions() as $q) {
            $answered = self::isAnswered($q->kind, $q->takesFiles(), $values[$q->key] ?? null, $fileCounts[$q->key] ?? 0);
            $row = &$sections[$q->section];
            $row['total']++;
            if ($answered) {
                $row['answered']++;
            }
            if ($q->required) {
                $row['required_total']++;
                if ($answered) {
                    $row['required_answered']++;
                }
            } elseif (! $answered) {
                $row['skipped'][] = $q->key;
            }
            unset($row);
        }
        $out = ['answered' => 0, 'total' => 0, 'required_total' => 0, 'required_answered' => 0];
        foreach ($sections as &$row) {
            $row['complete'] = $row['required_answered'] === $row['required_total'];
            foreach (array_keys($out) as $k) {
                $out[$k] += $row[$k];
            }
        }
        unset($row);

        return $out + ['complete' => $out['required_answered'] === $out['required_total'], 'sections' => array_values($sections)];
    }

    /** @param  array<string, mixed>|list<array<string, mixed>>|null  $value */
    public static function isAnswered(string $kind, bool $takesFiles, ?array $value, int $files): bool
    {
        if ($takesFiles && $files > 0) {
            return true;
        }

        return $kind !== 'file' && AnswerValue::isAnswered($value);
    }
}
