<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests;

/**
 * Minimal assertion base class for the dependency-free test runner.
 *
 * A test method is a public method whose name starts with `test`; it fails by throwing {@see AssertionFailed}.
 */
abstract class TestCase
{
    /**
     * Fails unless the two values are identical.
     */
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailed(sprintf(
                "%sExpected %s, got %s.",
                $message === '' ? '' : $message . ': ',
                var_export($expected, true),
                var_export($actual, true),
            ));
        }
    }

    /**
     * Fails unless the value is true.
     */
    protected function assertTrue(bool $actual, string $message = ''): void
    {
        $this->assertSame(true, $actual, $message);
    }

    /**
     * Creates an empty, unique temporary directory and returns its path; the runner removes it afterwards.
     */
    protected function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/per-cs-kit-test-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        TemporaryDirectories::register($directory);

        return $directory;
    }
}
