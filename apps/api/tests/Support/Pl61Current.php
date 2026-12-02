<?php

declare(strict_types=1);

namespace Tests\Support;

use Pest\TestSuite;
use RuntimeException;
use Tests\TestCase;

/**
 * The running test, typed, for helper functions that cannot use `$this` (Pest binds `$this` only inside the test closure).
 */
final class Pl61Current
{
    public static function test(): TestCase
    {
        $test = TestSuite::getInstance()->test;
        if (! $test instanceof TestCase) {
            throw new RuntimeException('Pl61Current::test() was called outside a running test.');
        }

        return $test;
    }
}
