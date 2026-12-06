<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Cli;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;

/**
 * Real PHP syntax and compile validation of the exact captured bytes (`php -l`), the required check `php-syntax-validation`.
 *
 * The engine tokenizer used elsewhere only parses the grammar, so it accepts sources that fail compilation (`break;` outside
 * a loop, a duplicate parameter name). Each source is handed to a separate `php -l` process through standard input, so the
 * bytes that the other checks examined are the bytes that PHP judges, no file is written and no source is executed (the
 * lint compiles only). The PHP that judges is the host PHP running this command, with its own ini settings; a source that
 * uses syntax newer than that PHP is rejected, never accepted.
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
        $diagnostics = [];
        $completed = true;
        foreach ($files as $file) {
            $verdict = $this->lint($file);
            if ($verdict instanceof Diagnostic) {
                $diagnostics[] = $verdict;
                $completed = $completed && $verdict->code !== 'SYNTAX_TOOL_FAILURE';
            }
        }

        return new SyntaxResult($diagnostics, $completed);
    }

    private function lint(SourceFile $file): ?Diagnostic
    {
        $command = [$this->phpBinary, '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'html_errors=0', '-d', 'error_reporting=-1', '-l'];
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return $this->failure($file->path, 'PHP could not be started for the syntax validation.');
        }
        $written = 0;
        $length = strlen($file->contents);
        while ($written < $length) {
            $chunk = @fwrite($pipes[0], substr($file->contents, $written, 65536));
            if ($chunk === false || $chunk === 0) {
                break;
            }
            $written += $chunk;
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $this->timeoutSeconds;
        $output = [1 => '', 2 => ''];
        $open = [1 => $pipes[1], 2 => $pipes[2]];
        foreach ($open as $stream) {
            stream_set_blocking($stream, false);
        }
        while ($open !== []) {
            $read = array_values($open);
            $write = null;
            $except = null;
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                foreach ($pipes as $index => $pipe) {
                    if ($index > 0) {
                        fclose($pipe);
                    }
                }
                proc_close($process);

                return $this->failure($file->path, 'PHP did not finish the syntax validation in ' . $this->timeoutSeconds . ' seconds.');
            }
            if (@stream_select($read, $write, $except, 1) === false) {
                break;
            }
            foreach ($open as $index => $stream) {
                $data = (string) fread($stream, 65536);
                $output[$index] .= $data;
                if (feof($stream)) {
                    fclose($stream);
                    unset($open[$index]);
                }
            }
        }
        $status = proc_close($process);

        if ($status === 0 && str_contains($output[1], self::OK)) {
            return null;
        }
        if ($status === 255 && preg_match('/^(?:PHP )?(Parse|Fatal) error:\s+(.+?) in Standard input code on line (\d+)/m', $output[1], $found) === 1) {
            return new Diagnostic(Outcome::Error, 'PHP_SYNTAX_INVALID', $file->path, (int) $found[3], 'PHP rejects this source (' . $found[1] . ' error): ' . trim($found[2]) . '.');
        }

        return $this->failure($file->path, 'PHP gave an unrecognised answer to the syntax validation (exit status ' . $status . ').');
    }

    private function failure(string $path, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Error, 'SYNTAX_TOOL_FAILURE', $path, 0, $message);
    }
}
