<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Tests\AssertionFailed;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The real entry point, as a process, with PHP set to print warnings: an expected file system failure gives its stable
 * finding and exit status, and PHP's own warning text (with its temporary path) reaches neither standard output nor standard error.
 */
final class EntrypointFilesystemWarningTest extends TestCase
{
    private const SOURCE = "<?php\n\ndeclare(strict_types=1);\n";

    /**
     * @return array{int, string, string}
     */
    private function entrypoint(string $toolBody, string $display, ?string $records = null): array
    {
        $directory = $this->temporaryDirectory();
        mkdir($directory . '/src');
        file_put_contents($directory . '/src/a.php', self::SOURCE);
        file_put_contents($directory . '/tool.php', "<?php\n" . $toolBody);
        if ($records !== null) {
            $this->assertTrue(touch($directory . '/' . $records) && chmod($directory . '/' . $records, 0));
        }
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=' . $display, '-d', 'log_errors=0', '-d', 'html_errors=0', '-d', 'error_reporting=-1', dirname(__DIR__, 2) . '/bin/per-cs-kit.php', 'check', '--tool=' . $directory . '/tool.php', ...($records === null ? [] : ['--records=' . $directory . '/' . $records]), 'src'],
            [1 => ['file', $directory . '/stdout.txt', 'w'], 2 => ['file', $directory . '/stderr.txt', 'w']],
            $pipes,
            $directory,
        );
        if (!is_resource($process)) {
            throw new AssertionFailed('the entry point process cannot be started');
        }
        $status = proc_close($process);
        $out = (string) file_get_contents($directory . '/stdout.txt');
        $err = (string) file_get_contents($directory . '/stderr.txt');

        return [$status, $out, $err];
    }

    public function testAnUnreadableRewrittenFileGivesTheStableFindingAndNoPhpWarning(): void
    {
        $this->requireNonRoot();
        $tool = 'if ($argv[1] === "list-files") { echo "\'./copy/src/a.php\'\n"; exit(0); } chmod(getcwd() . "/copy/src/a.php", 0); exit(0);';
        foreach (['1', 'stderr'] as $display) {
            [$status, $out, $err] = $this->entrypoint($tool, $display);
            $expected = "per-cs-kit check\nroots: src\nphp files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 4 of 8\n"
                . "UNRESOLVED INCOMPLETE_VERIFICATION - Required checks did not run: token-comparison, class-definition-lane, method-argument-space-lane, base-preset-lane.\n"
                . str_repeat("ERROR STRATEGY_B_TREE_CHANGED src/a.php A rewritten file cannot be read.\n", 3)
                . "RESULT ERROR exit=2 diagnostics=4\n";
            $this->assertSame(true, $out === $expected, 'display_errors=' . $display . ' standard output: ' . json_encode($out));
            $this->assertSame(2, $status);
            $this->assertSame(false, str_contains($out . $err, 'Warning'), 'display_errors=' . $display . ': no PHP warning');
            $this->assertSame(false, str_contains($out . $err, 'per-cs-kit-lane-'), 'display_errors=' . $display . ': no temporary path');
        }
    }

    public function testAnUnreadableRecordsFileIsAUsageErrorAndNoPhpWarning(): void
    {
        $this->requireNonRoot();
        [$status, $out, $err] = $this->entrypoint('exit(0);', '1', 'records.json');
        $this->assertSame(2, $status);
        $this->assertSame(true, $out === '', 'a usage error prints no report: ' . json_encode($out));
        $this->assertSame(true, str_starts_with($err, 'per-cs-kit: The review records file "') && str_contains($err, "/records.json\" cannot be read.\n"), 'the usage error: ' . json_encode($err));
        $this->assertSame(false, str_contains($err, 'Warning'), 'no PHP warning');
    }

    public function testAnUnreadableToolOutputIsAFailureAndNeverAnEmptySuccess(): void
    {
        $this->requireNonRoot();
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->markSkipped('the tool can only remove the permission of its own output file through /dev/stdout on Linux');
        }
        $tool = 'if ($argv[1] === "list-files") { echo "\'./copy/src/a.php\'\n"; chmod((string) realpath("/dev/stdout"), 0); } exit(0);';
        [$status, $out, $err] = $this->entrypoint($tool, '1');
        $this->assertSame(2, $status);
        $this->assertSame(true, str_contains($out, "ERROR STRATEGY_B_WORKSPACE_FAILED - The output of the base tool (list) cannot be read.\n"), 'the stable finding: ' . json_encode($out));
        $this->assertSame(false, str_contains($out . $err, 'Warning'), 'no PHP warning');
    }
}
