<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Cli;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\Report\OneLine;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Source\SourceInventory;
use Maatify\PerCsKit\StrategyB\FixerRunner;
use Maatify\PerCsKit\StrategyB\ProcessFixerRunner;

/**
 * The `per-cs-kit` command line: `check` runs the composed verification over directories and prints one verdict.
 *
 * Exit status (the contract of the verdict): 0 every required check ran and found nothing, 8 at least one violation,
 * 3 nothing is wrong that the checks could prove but the verification is not complete or something was left undecided
 * (an Unresolved finding, a required check that did not run), 2 an error (an input, a tool, a source that cannot be
 * judged, a usage mistake). The worst outcome wins and an Error outranks a Violation. Nothing is written below the
 * roots: the base tool works on disposable copies.
 */
final class Application
{
    private const string USAGE = <<<'TEXT'
        Usage: per-cs-kit check [--tool=<php-cs-fixer executable>] [--records=<file>] [--php-source=<file>]... <directory>...
               per-cs-kit --help

        check    Verify every PHP source file (suffix .php) below each directory against PER-CS 3.1;
                 a file that starts as PHP under another name is reported as unresolved, never skipped.
                 Directories are relative to the current directory; none may repeat or contain another.
        --tool   The php-cs-fixer executable. Default: the copy installed next to this package.
        --records  The review records of fall-through claims (one record per line, DEC-009).
        --php-source  A file, relative to the current directory and below a directory, that you declare as maintained PHP source
                 (repeatable, exact paths only). It adds to the automatic identification; a declared file whose name is not
                 .php is not examined by the checks, so it is reported as unresolved (exit 3), even when it is flawless.
        Exit status: 0 verified, 8 violation, 3 incomplete or unresolved, 2 error or usage.

        TEXT;

    /**
     * @param \Closure(string): void $out Writes to the standard output.
     * @param \Closure(string): void $err Writes to the standard error.
     * @param \Closure(string): FixerRunner $runnerFor Builds the lane runner for a tool executable.
     * @param PhpSyntaxValidator $syntax The real syntax validation.
     */
    public function __construct(
        private readonly \Closure $out,
        private readonly \Closure $err,
        private readonly \Closure $runnerFor,
        private readonly PhpSyntaxValidator $syntax,
    ) {}

    /**
     * Builds the application that runs the real tool and the host PHP.
     *
     * @param \Closure(string): void $out
     * @param \Closure(string): void $err
     */
    public static function native(\Closure $out, \Closure $err): self
    {
        return new self($out, $err, static fn(string $tool): FixerRunner => new ProcessFixerRunner($tool, 300, null, PHP_BINARY, $err), new PhpSyntaxValidator());
    }

    /**
     * Runs the command and returns the process exit status.
     *
     * @param list<string> $arguments The arguments after the program name.
     */
    public function run(array $arguments): int
    {
        if ($arguments === [] || in_array($arguments[0], ['--help', '-h', 'help'], true)) {
            ($arguments === [] ? $this->err : $this->out)(self::USAGE);

            return $arguments === [] ? 2 : 0;
        }
        if ($arguments[0] !== 'check') {
            return $this->usageError('Unknown command "' . $arguments[0] . '".');
        }
        $tool = null;
        $records = null;
        $declared = [];
        $roots = [];
        foreach (array_slice($arguments, 1) as $argument) {
            if (str_starts_with($argument, '--tool=')) {
                $tool = substr($argument, 7);
            } elseif (str_starts_with($argument, '--records=')) {
                $records = substr($argument, 10);
            } elseif (str_starts_with($argument, '--php-source=')) {
                $declared[] = substr($argument, 13);
            } elseif (str_starts_with($argument, '-')) {
                return $this->usageError('Unknown option "' . $argument . '".');
            } else {
                $roots[] = $argument;
            }
        }
        if ($roots === []) {
            return $this->usageError('At least one directory is required.');
        }
        foreach ($roots as $root) {
            if (str_starts_with($root, '/') || preg_match('#(?:\A|/)\.\.(?:/|\z)#', $root) === 1) {
                return $this->usageError('The directory "' . $root . '" must be relative to the current directory and must not contain "..".');
            }
        }
        foreach ($declared as $path) {
            if (str_starts_with($path, '/') || preg_match('#(?:\A|/)\.\.(?:/|\z)#', $path) === 1) {
                return $this->usageError('The declared PHP source "' . $path . '" must be relative to the current directory and must not contain "..".');
            }
        }
        $tool ??= self::installedTool();
        if ($tool === null || $tool === '' || !is_file($tool)) {
            return $this->usageError('The php-cs-fixer executable was not found; install this package with its dependencies or pass --tool=<executable>.');
        }
        $ledger = RecordLedger::none();
        $recordDiagnostics = [];
        if ($records !== null) {
            $contents = is_file($records) ? SourceInventory::quietly(static fn(): string|false => file_get_contents($records)) : false;
            if ($contents === false) {
                return $this->usageError('The review records file "' . $records . '" cannot be read.');
            }
            [$ledger, $recordDiagnostics] = RecordLedger::parse($contents);
        }

        $run = (new ComposedVerification(($this->runnerFor)($tool), $this->syntax))->run($roots, $ledger, $recordDiagnostics, $declared);
        $report = $run->report;
        ($this->out)(sprintf(
            "per-cs-kit check\nroots: %s\nphp files captured: %d\nphp files examined: %d\nother files not examined: %d\nrequired checks executed: %d of %d\n%s",
            implode(' ', array_map(OneLine::escape(...), $roots)),
            $run->captured,
            $run->examined,
            $run->ignored,
            count(RequiredChecks::all()) - count($report->missingChecks()),
            count(RequiredChecks::all()),
            $report->render(),
        ));

        return $report->exitCode();
    }

    /**
     * Returns the base tool installed beside this package, or null: as a dependency (`vendor/maatify/php-per-cs-kit`) or in
     * a checkout with its own `vendor/`. No environment variable chooses it.
     */
    private static function installedTool(): ?string
    {
        foreach ([dirname(__DIR__, 4), dirname(__DIR__, 2) . '/vendor'] as $vendor) {
            $candidate = $vendor . '/friendsofphp/php-cs-fixer/php-cs-fixer';
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function usageError(string $message): int
    {
        ($this->err)('per-cs-kit: ' . OneLine::escape($message) . "\n\n" . self::USAGE);

        return 2;
    }
}
