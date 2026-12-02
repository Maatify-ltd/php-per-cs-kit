<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Tests\MutationVerdict;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The classification of a mutant run: only an ordinary, complete assertion failure kills a mutant.
 */
final class MutationVerdictTest extends TestCase
{
    public function testAPassingRunMeansTheMutantSurvived(): void
    {
        $this->assertSame(MutationVerdict::SURVIVED, MutationVerdict::classify(0, "tests: 10 passed, 0 failed, 0 skipped\n", 10));
    }

    public function testACompleteRunWithAnAssertionFailureKillsTheMutant(): void
    {
        $output = "PASS A::a\nFAIL A::b: expected x\ntests: 9 passed, 1 failed, 0 skipped\n";
        $this->assertSame(MutationVerdict::KILLED, MutationVerdict::classify(1, $output, 10));
    }

    public function testABrokenProgramIsInvalidEvenWhenAnAssertionAlsoFailed(): void
    {
        $withError = "FAIL A::b: expected x\nERROR A::c: TypeError: boom\ntests: 8 passed, 2 failed, 0 skipped\n";
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(1, $withError, 10), 'an ERROR line beside a FAIL line');
        $fatal = "FAIL A::b: x\nPHP Fatal error:  Uncaught Error\ntests: 9 passed, 1 failed, 0 skipped\n";
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(1, $fatal, 10), 'a fatal error notice');
    }

    public function testInfrastructureOutcomesAreInvalid(): void
    {
        $failing = "FAIL A::b: x\ntests: 9 passed, 1 failed, 0 skipped\n";
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(255, $failing, 10), 'another exit status');
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(1, "FAIL A::b: x\n", 10), 'no summary: the run did not finish');
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(1, "FAIL A::b: x\ntests: 4 passed, 1 failed, 0 skipped\n", 10), 'fewer tests than the baseline');
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(1, "FAIL A::b: x\ntests: 8 passed, 1 failed, 1 skipped\n", 10), 'a skip');
        $this->assertSame(MutationVerdict::INVALID, MutationVerdict::classify(1, "tests: 10 passed, 0 failed, 0 skipped\n", 10), 'a failing status with no assertion failure');
    }
}
