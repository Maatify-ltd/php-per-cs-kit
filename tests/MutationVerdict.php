<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests;

/**
 * Judges the run of the unit suite against one mutant (used by scripts/tests/mutation-switch-checker.php).
 *
 * A mutant is killed only by an ordinary assertion failure: the suite ran to its end with exit status 1, found exactly
 * the baseline's tests, skipped none, reported at least one FAIL line and no ERROR line. Anything else that is not a pass
 * (a crash, an ERROR beside a FAIL, a missing or short summary, a skip, another exit status) proves nothing about the
 * decision the mutant targets and is invalid, never killed.
 */
final class MutationVerdict
{
    public const string KILLED = 'killed';

    public const string SURVIVED = 'survived';

    public const string INVALID = 'invalid';

    /**
     * Classifies the exit status and the complete output of a suite run on a mutant.
     *
     * @param int $status Exit status of the run.
     * @param string $output Standard output and error of the run.
     * @param int $expectedTests Number of tests of the unmutated baseline.
     */
    public static function classify(int $status, string $output, int $expectedTests): string
    {
        if ($status === 0) {
            return self::SURVIVED;
        }
        $summarised = preg_match('/^tests: (\d+) passed, (\d+) failed, (\d+) skipped$/m', $output, $match) === 1;
        $complete = $summarised && (int) $match[1] + (int) $match[2] === $expectedTests && (int) $match[3] === 0;
        $assertion = preg_match('/^FAIL /m', $output) === 1;
        $broken = preg_match('/^ERROR /m', $output) === 1 || preg_match('/^(?:PHP )?(?:Fatal error|Parse error)/m', $output) === 1;

        return $status === 1 && $complete && $assertion && !$broken ? self::KILLED : self::INVALID;
    }
}
