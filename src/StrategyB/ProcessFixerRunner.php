<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\OneLine;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Source\SourceInventory;

/**
 * Runs the real base tool in a disposable directory built from captured bytes.
 *
 * The directory holds a `copy/` tree of the given files, a generated configuration and the tool's captured output. The
 * configuration selects exactly the lane's rules from the installed `@PER-CS3x0` preset with the options the preset
 * resolves, no risky rule, no cache, and a finder over `copy/` only. Before the rewrite the tool's own file listing must
 * equal the given paths. After it, the tree must hold exactly those paths as regular files. Any other state, a non-zero
 * exit, a start failure or a timeout is a failure with its own code, never an empty result. The caller's tree is never
 * read or written. The tool binary is an argument of the caller, not an environment override.
 */
final class ProcessFixerRunner implements FixerRunner
{
    /** Environment variables of the caller that the tool must never inherit: they bypass the tool's own environment checks (DEC-005). */
    private const array SCRUBBED_ENVIRONMENT = ['PHP_CS_FIXER_IGNORE_ENV'];

    private readonly string $toolBinary;

    private readonly string $workspaceRoot;

    /**
     * @param string $toolBinary Executable of the tool.
     * @param int $timeoutSeconds Longest time one tool invocation may take.
     * @param string|null $workspaceRoot Directory that holds the disposable workspace; the system temporary directory when null.
     * @param string $phpBinary The PHP that runs the tool, started with the effective `short_open_tag` of the running PHP.
     * @param (\Closure(string): void)|null $notice Receives the volatile detail of a failure (what the tool or the file system said)
     *        as one escaped, bounded line. It is never part of a finding: the finding carries only the stable reason.
     */
    public function __construct(string $toolBinary, private readonly int $timeoutSeconds = 300, ?string $workspaceRoot = null, private readonly string $phpBinary = PHP_BINARY, private readonly ?\Closure $notice = null)
    {
        // The tool runs with the disposable workspace as its working directory, so the path must not depend on the caller's.
        $this->toolBinary = realpath($toolBinary) ?: $toolBinary;
        $this->workspaceRoot = $workspaceRoot ?? sys_get_temp_dir();
    }

    public function run(FixerLane $lane, array $files): FixerRunResult
    {
        if (!is_file($this->toolBinary)) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_TOOL_MISSING', 'The base tool executable does not exist.'));
        }
        $workdir = $this->workspaceRoot . '/per-cs-kit-lane-' . bin2hex(random_bytes(8));
        if (!@mkdir($workdir . '/copy', 0700, true)) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_WORKSPACE_FAILED', 'The disposable workspace cannot be created.'));
        }
        try {
            return $this->runIn($workdir, $lane, $files);
        } finally {
            self::remove($workdir);
        }
    }

    /**
     * Returns the configuration file text for a lane: the resolved options of the preset for exactly the lane's rules.
     */
    public static function configuration(FixerLane $lane): string
    {
        $displaced = var_export(FixerLane::DISPLACED_RULES, true);
        $laneName = var_export($lane->value, true);

        return <<<PHP
            <?php

            declare(strict_types=1);

            use PhpCsFixer\\Config;
            use PhpCsFixer\\Finder;
            use PhpCsFixer\\RuleSet\\RuleSet;

            \$preset = (new RuleSet(['@PER-CS3x0' => true]))->getRules();
            \$displaced = $displaced;
            \$lane = $laneName;
            if (\$lane === 'other_rules') {
                \$rules = array_diff_key(\$preset, array_flip(\$displaced));
            } elseif (isset(\$preset[\$lane])) {
                \$rules = [\$lane => \$preset[\$lane]];
            } else {
                throw new RuntimeException('The preset does not define the rule ' . \$lane . '.');
            }
            if (\$rules === []) {
                throw new RuntimeException('The lane selects no rule.');
            }

            return (new Config())
                ->setRules(\$rules)
                ->setRiskyAllowed(false)
                ->setUsingCache(false)
                ->setFinder(Finder::create()->in(__DIR__ . '/copy')->name('/\\.php\$/i')->ignoreDotFiles(false)->ignoreVCS(false));

            PHP;
    }

    /**
     * @param list<SourceFile> $files
     */
    private function runIn(string $workdir, FixerLane $lane, array $files): FixerRunResult
    {
        $expected = [];
        foreach ($files as $file) {
            if (!self::isSafeRelativePath($file->path) || preg_match('/\.php\z/i', $file->path) !== 1) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_PATH_REFUSED', 'The path is not a safe relative PHP path.', $file->path));
            }
            if (isset($expected[$file->path])) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_PATH_REFUSED', 'The path is given twice.', $file->path));
            }
            $expected[$file->path] = true;
            $target = $workdir . '/copy/' . $file->path;
            if (SourceInventory::quietly(static fn(): bool => is_dir(dirname($target)) || mkdir(dirname($target), 0700, true)) !== true || SourceInventory::quietly(static fn(): int|false => file_put_contents($target, $file->contents)) !== strlen($file->contents)) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_WORKSPACE_FAILED', 'A source copy cannot be written.', $file->path));
            }
        }
        $identity = self::rootIdentity($workdir . '/copy');
        if ($identity === null) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'The copy root is not a real directory.'));
        }
        $config = $workdir . '/config.php';
        if (SourceInventory::quietly(static fn(): int|false => file_put_contents($config, self::configuration($lane))) === false) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_WORKSPACE_FAILED', 'The tool configuration cannot be written.'));
        }

        $listing = $this->invoke($workdir, ['list-files', '--config=' . $config], 'list');
        if ($listing instanceof Diagnostic) {
            return FixerRunResult::failed($listing);
        }
        $listed = [];
        foreach (explode("\n", trim($listing)) as $line) {
            if ($line === '') {
                continue;
            }
            // The tool prints each path shell-quoted, with an embedded quote written as '\'' .
            if (preg_match("/\A'(.*)'\z/s", $line, $quoted) !== 1) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_COVERAGE_MISMATCH', 'The tool file listing has a line in an unrecognised form.'));
            }
            $listed[] = (string) preg_replace('#\A(?:\./)?copy/#', '', str_replace("'\\''", "'", $quoted[1]));
        }
        $given = array_keys($expected);
        sort($listed, SORT_STRING);
        sort($given, SORT_STRING);
        if ($listed !== $given) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_COVERAGE_MISMATCH', 'The tool examines a different set of files than the inventory captured (' . count($listed) . ' listed, ' . count($given) . ' captured).'));
        }

        if (self::rootIdentity($workdir . '/copy') !== $identity) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'The tool listing replaced or redirected the copy root.'));
        }
        $rewrite = $this->invoke($workdir, ['fix', '--config=' . $config, '--using-cache=no', '--no-interaction', '--no-ansi', '--show-progress=none'], 'fix');
        if ($rewrite instanceof Diagnostic) {
            return FixerRunResult::failed($rewrite);
        }

        if (self::rootIdentity($workdir . '/copy') !== $identity) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'The tool replaced or redirected the copy root.'));
        }

        return $this->readBack($workdir . '/copy', array_keys($expected));
    }

    /**
     * Runs the tool once and returns its standard output, or the failure.
     *
     * @param list<string> $arguments
     */
    private function invoke(string $workdir, array $arguments, string $name): string|Diagnostic
    {
        $out = $workdir . '/' . $name . '.out';
        $err = $workdir . '/' . $name . '.err';
        $process = @proc_open(
            [$this->phpBinary, '-d', 'short_open_tag=' . (filter_var(ini_get('short_open_tag'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0'), $this->toolBinary, ...$arguments],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']],
            $pipes,
            $workdir,
            self::environment(),
        );
        if (!is_resource($process)) {
            return $this->failure('STRATEGY_B_TOOL_START_FAILED', 'The base tool cannot be started.');
        }
        $deadline = time() + $this->timeoutSeconds;
        $exit = -1;
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = $status['exitcode'];
                break;
            }
            if (time() > $deadline) {
                proc_terminate($process, 9);
                proc_close($process);

                return $this->failure('STRATEGY_B_TOOL_TIMEOUT', 'The base tool did not finish within ' . $this->timeoutSeconds . ' seconds.');
            }
            usleep(20000);
        }
        proc_close($process);
        if ($exit !== 0) {
            $this->note(sprintf('base tool (%s) reported', $name), (string) @file_get_contents($err), $workdir);

            return $this->failure('STRATEGY_B_TOOL_FAILED', sprintf('The base tool (%s) ended with exit status %d (%s).', $name, $exit, self::describeStatus($exit)));
        }

        $output = SourceInventory::quietly(static fn(): string|false => file_get_contents($out));
        if ($output === false) {
            return $this->failure('STRATEGY_B_WORKSPACE_FAILED', sprintf('The output of the base tool (%s) cannot be read.', $name));
        }

        return $output;
    }

    /**
     * Reads the tree back and requires exactly the given files as regular files.
     *
     * @param list<string> $paths
     */
    private function readBack(string $copy, array $paths): FixerRunResult
    {
        try {
            return $this->collect($copy, $paths);
        } catch (\Throwable $error) {
            $this->note('the rewritten tree cannot be read', $error->getMessage(), dirname($copy));

            return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_UNREADABLE', 'The rewritten tree cannot be read.'));
        }
    }

    /**
     * @param list<string> $paths
     */
    private function collect(string $copy, array $paths): FixerRunResult
    {
        $found = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($copy, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            if (!$entry instanceof \SplFileInfo) {
                continue;
            }
            $relative = substr($entry->getPathname(), strlen($copy) + 1);
            if ($entry->isLink()) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'The tool left a symbolic link in the copy.', $relative));
            }
            if ($entry->isDir()) {
                continue;
            }
            if (!$entry->isFile()) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'The tool left an unsupported entry in the copy.', $relative));
            }
            $bytes = SourceInventory::quietly(static fn(): string|false => file_get_contents($entry->getPathname()));
            if ($bytes === false) {
                return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'A rewritten file cannot be read.', $relative));
            }
            $found[$relative] = $bytes;
        }
        $names = array_keys($found);
        sort($names, SORT_STRING);
        sort($paths, SORT_STRING);
        if ($names !== $paths) {
            return FixerRunResult::failed($this->failure('STRATEGY_B_TREE_CHANGED', 'The tool added or removed a file.'));
        }

        return FixerRunResult::completed($found);
    }

    /**
     * Hands the volatile detail of a failure to the notice, apart from the finding: the exact workspace path (as given and as
     * resolved) is named `<workspace>`, at most 400 bytes are kept without cutting a valid UTF-8 character, and the line is
     * escaped like every line of the report. Nothing happens without a notice; the finding is the same either way.
     */
    private function note(string $about, string $detail, string $workdir): void
    {
        if ($this->notice === null) {
            return;
        }
        $detail = trim($detail);
        foreach (array_unique(array_filter([$workdir, realpath($workdir) ?: ''], static fn(string $path): bool => $path !== '')) as $path) {
            $detail = str_replace($path, '<workspace>', $detail);
        }
        if (strlen($detail) > 400) {
            $cut = 400;
            while ($cut > 0 && (ord($detail[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $detail = substr($detail, 0, $cut);
        }
        ($this->notice)('per-cs-kit: note (not part of the report): ' . $about . ($detail === '' ? '' : ': ' . OneLine::escape($detail)) . "\n");
    }

    private static function describeStatus(int $exit): string
    {
        return match ($exit) {
            1 => 'general error',
            4 => 'a file has invalid syntax',
            8 => 'changes found in dry-run',
            16 => 'configuration error',
            32 => 'fixer configuration error',
            64 => 'exception within the tool',
            default => 'unrecognised status',
        };
    }

    /**
     * Returns the caller's environment without the variables that would let the tool bypass its own checks.
     *
     * @return array<string, string>
     */
    private static function environment(): array
    {
        $environment = [];
        foreach (getenv() as $name => $value) {
            if (!in_array($name, self::SCRUBBED_ENVIRONMENT, true)) {
                $environment[$name] = $value;
            }
        }

        return $environment;
    }

    /**
     * Returns the device and inode of a path that is a real directory (not a link), or null.
     */
    private static function rootIdentity(string $path): ?string
    {
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0040000) {
            return null;
        }

        return $stat['dev'] . ':' . $stat['ino'];
    }

    private static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || str_starts_with($path, '/') || preg_match('/[\x00-\x1f\x7f\\\\]/', $path) === 1) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function failure(string $code, string $message, string $path = ''): Diagnostic
    {
        return new Diagnostic(Outcome::Error, $code, $path, 0, $message);
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || !is_dir($path)) {
            @unlink($path);

            return;
        }
        @chmod($path, 0700);
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }
        @rmdir($path);
    }
}
