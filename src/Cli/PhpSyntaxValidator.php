<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Cli;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Source\SourceInventory;

/**
 * Real PHP syntax and compile validation of the exact captured bytes (`php -l`), the required check `php-syntax-validation`.
 *
 * The engine tokenizer used elsewhere only parses the grammar, so it accepts sources that fail compilation (`break;` outside
 * a loop, a duplicate parameter name). Each source is handed to a separate `php -l` process through standard input, so the
 * bytes that the other checks examined are the bytes that PHP judges (they are written only to a private, disposable file
 * that PHP reads as its standard input, and the caller's tree is never touched) and no source is executed (the lint compiles only). The PHP that judges is the host PHP running this command; a source that uses syntax newer than that PHP is
 * rejected, never accepted. One parser setting is passed on explicitly because it changes what the bytes mean: the effective
 * `short_open_tag` of the running PHP (the one the command's own tokenizer used), so that the parser and the lint read a `<?`
 * the same way. Any other ini setting of the host is not claimed to be carried over.
 *
 * A rejected source is an Error (`PHP_SYNTAX_INVALID`), like an unparsable one: it is not a style violation and it is never
 * a pass. A process that cannot start, that exceeds its time limit or that gives an answer this class does not recognise is
 * an Error (`SYNTAX_TOOL_FAILURE`) and the validation is then not completed.
 */
final class PhpSyntaxValidator
{
    private const string OK = 'No syntax errors detected in Standard input code';

    /**
     * @param string $phpBinary The PHP that judges the sources.
     * @param int $timeoutSeconds Longest time one source may take.
     */
    public function __construct(private readonly string $phpBinary = PHP_BINARY, private readonly int $timeoutSeconds = 60) {}

    /**
     * Validates every source; the result holds a finding for each rejected source.
     *
     * @param list<SourceFile> $files
     */
    public function validate(array $files): SyntaxResult
    {
        $workdir = sys_get_temp_dir() . '/per-cs-kit-lint-' . bin2hex(random_bytes(8));
        if (!@mkdir($workdir, 0700)) {
            $failure = array_map(fn(SourceFile $file): Diagnostic => $this->failure($file->path, 'The disposable directory of the syntax validation cannot be created.'), $files);

            return new SyntaxResult($failure, false);
        }
        $diagnostics = [];
        $completed = true;
        try {
            foreach ($files as $file) {
                $verdict = $this->lint($workdir, $file);
                if ($verdict instanceof Diagnostic) {
                    $diagnostics[] = $verdict;
                    $completed = $completed && $verdict->code !== 'SYNTAX_TOOL_FAILURE';
                }
            }
        } finally {
            foreach (['in', 'out', 'err'] as $name) {
                @unlink($workdir . '/' . $name);
            }
            @rmdir($workdir);
        }

        return new SyntaxResult($diagnostics, $completed);
    }

    private function lint(string $workdir, SourceFile $file): ?Diagnostic
    {
        if (SourceInventory::quietly(static fn(): int|false => file_put_contents($workdir . '/in', $file->contents)) !== strlen($file->contents)) {
            return $this->failure($file->path, 'The source cannot be handed to PHP for the syntax validation.');
        }
        $process = @proc_open(
            [$this->phpBinary, '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'html_errors=0', '-d', 'error_reporting=-1', '-d', 'short_open_tag=' . (filter_var(ini_get('short_open_tag'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0'), '-l'],
            [0 => ['file', $workdir . '/in', 'r'], 1 => ['file', $workdir . '/out', 'w'], 2 => ['file', $workdir . '/err', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            return $this->failure($file->path, 'PHP could not be started for the syntax validation.');
        }
        $deadline = time() + $this->timeoutSeconds;
        $status = -1;
        while (true) {
            $state = proc_get_status($process);
            if (!$state['running']) {
                $status = $state['exitcode'];
                break;
            }
            if (time() > $deadline) {
                proc_terminate($process, 9);
                proc_close($process);

                return $this->failure($file->path, 'PHP did not finish the syntax validation in ' . $this->timeoutSeconds . ' seconds.');
            }
            usleep(5000);
        }
        proc_close($process);
        $output = (string) SourceInventory::quietly(static fn(): string|false => file_get_contents($workdir . '/out'));

        if ($status === 0 && str_contains($output, self::OK)) {
            return null;
        }
        if ($status === 255 && preg_match('/^(?:PHP )?(Parse|Fatal) error:\s+(.+?) in Standard input code on line (\d+)/m', $output, $found) === 1) {
            return new Diagnostic(Outcome::Error, 'PHP_SYNTAX_INVALID', $file->path, (int) $found[3], 'PHP rejects this source (' . $found[1] . ' error): ' . trim($found[2]) . '.');
        }

        return $this->failure($file->path, 'PHP gave an unrecognised answer to the syntax validation (exit status ' . $status . ').');
    }

    private function failure(string $path, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Error, 'SYNTAX_TOOL_FAILURE', $path, 0, $message);
    }
}
