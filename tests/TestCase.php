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
     * Fails when the value is null; afterwards static analysis knows it is not null.
     *
     * @phpstan-assert !null $actual
     */
    protected function assertNotNull(mixed $actual, string $message = ''): void
    {
        if ($actual === null) {
            throw new AssertionFailed(($message === '' ? '' : $message . ': ') . 'Expected a value, got null.');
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
     * Ends the test as skipped with an explicit reason; the runner reports it and, in a qualification environment, fails on it.
     *
     * @throws SkippedTest Always.
     */
    protected function markSkipped(string $reason): never
    {
        throw new SkippedTest($reason);
    }

    /**
     * Skips the test explicitly unless the process runs as an unprivileged user (permission controls need that).
     */
    protected function requireNonRoot(): void
    {
        if (!function_exists('posix_geteuid')) {
            $this->markSkipped('the posix extension is not available');
        }
        if (posix_geteuid() === 0) {
            $this->markSkipped('permission controls cannot run as root');
        }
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
