<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Fake;

use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\FixerRunner;
use Maatify\PerCsKit\StrategyB\FixerRunResult;

/**
 * A stand-in for the base tool that applies a scripted rewrite, so that the accounting can be tested without the tool.
 */
final class FakeFixerRunner implements FixerRunner
{
    /** @var list<array{FixerLane, list<SourceFile>}> */
    public array $calls = [];

    /**
     * @param \Closure(FixerLane, list<SourceFile>): FixerRunResult $script
     */
    public function __construct(private readonly \Closure $script) {}

    /**
     * Returns a runner whose tool rewrites each file by a text replacement.
     *
     * @param array<string, array{string, string}> $replacements Path to the search and replace texts.
     */
    public static function rewriting(array $replacements): self
    {
        return new self(static function (FixerLane $lane, array $files) use ($replacements): FixerRunResult {
            $result = [];
            foreach ($files as $file) {
                $result[$file->path] = isset($replacements[$file->path])
                    ? str_replace($replacements[$file->path][0], $replacements[$file->path][1], $file->contents)
                    : $file->contents;
            }

            return FixerRunResult::completed($result);
        });
    }

    public function run(FixerLane $lane, array $files): FixerRunResult
    {
        $this->calls[] = [$lane, $files];

        return ($this->script)($lane, $files);
    }
}
