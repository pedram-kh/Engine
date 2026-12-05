<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire;

use App\Modules\Portal\Services\ClientEmail;
use App\Modules\Strategy\Services\StrategyText;

/**
 * PL-6X.1: turns what a person sent into the stored shape of one question, or refuses it with a plain code. Pure: no database, no log.
 * An empty value clears the answer (returns null). The text of an answer is never put in a message or a code.
 */
final class AnswerValue
{
    /**
     * @return array<string, mixed>|list<array<string, mixed>>|null the value to store, or null for "no answer"
     *
     * @throws QuestionnaireRefused
     */
    public static function normalise(Question $q, mixed $raw): ?array
    {
        if ($q->kind === 'file') {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'This question is answered with files.');
        }

        return match ($q->kind) {
            'text' => self::text($q, $raw),
            'link' => self::link($q, $raw),
            'number' => self::number($q, $raw),
            'single', 'multi' => self::choice($q, $raw),
            'people' => self::people($q, $raw),
            'rows' => self::rows($q, $raw),
            default => throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'Not an answer.'),
        };
    }

    /** True when a stored value counts as an answer (real answers only, ruling 2). */
    public static function isAnswered(?array $value): bool
    {
        return $value !== null && $value !== [];
    }

    public static function https(string $url, int $max): string
    {
        if (mb_strlen($url) > $max) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_LONG, 'That link is too long.');
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])
            || filter_var($url, FILTER_VALIDATE_URL) === false || preg_match('/[\s<>"\'\\\\]/', $url) === 1) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_LINK, 'Use a link that starts with https://.');
        }

        return $url;
    }

    private static function text(Question $q, mixed $raw): ?array
    {
        $arr = self::asArray($raw);
        $text = StrategyText::clean($arr['text'] ?? (is_string($raw) ? $raw : null));
        if ($text === null) {
            return null;
        }
        if (mb_strlen($text) > $q->max) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_LONG, 'That answer is too long.');
        }

        return ['text' => $text];
    }

    private static function link(Question $q, mixed $raw): ?array
    {
        $arr = self::asArray($raw);
        $url = StrategyText::clean($arr['url'] ?? (is_string($raw) ? $raw : null));
        if ($url === null) {
            return null;
        }

        return ['url' => self::https($url, $q->max)];
    }

    private static function number(Question $q, mixed $raw): ?array
    {
        $arr = self::asArray($raw);
        $n = $arr['number'] ?? (is_scalar($raw) ? $raw : null);
        if ($n === null || $n === '') {
            return null;
        }
        if (is_string($n)) {
            $n = str_replace(',', '.', trim($n));
        }
        if (! is_numeric($n) || is_bool($n)) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_NUMBER, 'That is not a number.');
        }
        $n = $n + 0;
        if ($n < 0 || $n > $q->max) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_NUMBER, 'That number is out of range.');
        }
        if (is_float($n)) {
            $n = round($n, 2);
        }

        return ['number' => $n];
    }

    private static function choice(Question $q, mixed $raw): ?array
    {
        $arr = self::asArray($raw);
        $choice = $arr['choice'] ?? null;
        if (is_string($choice)) {
            $choice = [$choice];
        }
        $other = StrategyText::clean($arr['other'] ?? null);
        if (($choice === null || $choice === []) && $other === null) {
            return null;
        }
        if (! is_array($choice) || ! array_is_list($choice)) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_CHOICE, 'Pick from the options.');
        }
        $choice = array_values(array_unique(array_map(static fn ($c): string => is_scalar($c) ? (string) $c : '', $choice)));
        $limit = $q->kind === 'single' ? 1 : max(1, $q->max);
        $allowed = $q->options;
        foreach ($choice as $c) {
            if (! in_array($c, $allowed, true)) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_CHOICE, 'Pick from the options.');
            }
        }
        $count = count($choice) + ($other !== null ? 1 : 0);
        if ($count > $limit) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_CHOICE, 'Too many options picked.');
        }
        $out = ['choice' => $choice];
        if ($other !== null) {
            if (! $q->allowOther) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_CHOICE, 'This question has no free option.');
            }
            if (mb_strlen($other) > QuestionnaireDefinition::OTHER_MAX) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_LONG, 'That answer is too long.');
            }
            $out['other'] = $other;
        }
        if ($q->details !== []) {
            $detail = $arr['detail'] ?? null;
            if ($detail !== null && $detail !== '' && ! in_array($detail, $q->details, true)) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_NOT_A_CHOICE, 'Pick from the options.');
            }
            if (is_string($detail) && $detail !== '') {
                $out['detail'] = $detail;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>>|null */
    private static function people(Question $q, mixed $raw): ?array
    {
        $rows = self::rowsOf($raw);
        $out = [];
        foreach ($rows as $row) {
            $name = StrategyText::clean($row['name'] ?? null);
            $role = StrategyText::clean($row['role'] ?? null);
            $email = StrategyText::clean($row['email'] ?? null);
            if ($name === null && $role === null && $email === null) {
                continue;
            }
            if ($name === null || mb_strlen($name) > 160 || ($role !== null && mb_strlen($role) > 120)) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_LONG, 'Check the name and the role.');
            }
            $normal = $email === null ? null : ClientEmail::normalise($email);
            if ($email !== null && ($normal === null || mb_strlen($email) > 320)) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'Check the e-mail address.');
            }
            $out[] = ['name' => $name, 'role' => $role, 'email' => $email === null ? null : $normal];
        }
        if ($out === []) {
            return null;
        }
        if (count($out) > $q->max) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_MANY_ROWS, 'Too many rows.');
        }

        return $out;
    }

    /** @return list<array<string, mixed>>|null */
    private static function rows(Question $q, mixed $raw): ?array
    {
        $out = [];
        foreach (self::rowsOf($raw) as $row) {
            $clean = [];
            foreach ($q->fields as $field => $max) {
                $text = StrategyText::clean($row[$field] ?? null);
                if ($text === null) {
                    continue;
                }
                if (str_starts_with($field, 'url_')) {
                    $text = self::https($text, $max);
                } elseif (mb_strlen($text) > $max) {
                    throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_LONG, 'That is too long.');
                }
                $clean[$field] = $text;
            }
            if ($clean !== []) {
                $out[] = $clean;
            }
        }
        if ($out === []) {
            return null;
        }
        if (count($out) > $q->max) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_TOO_MANY_ROWS, 'Too many rows.');
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function rowsOf(mixed $raw): array
    {
        $list = is_array($raw) && array_key_exists('rows', $raw) ? $raw['rows'] : $raw;
        if ($list === null || $list === '') {
            return [];
        }
        if (! is_array($list) || ! array_is_list($list)) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'Send a list of rows.');
        }
        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'Send a list of rows.');
            }
            $out[] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function asArray(mixed $raw): array
    {
        return is_array($raw) ? $raw : [];
    }
}
