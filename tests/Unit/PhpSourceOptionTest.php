<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Cli\Application;
use Maatify\PerCsKit\Cli\PhpSyntaxValidator;
use Maatify\PerCsKit\StrategyB\FixerRunner;
use Maatify\PerCsKit\Tests\Fake\FakeFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * `check --php-source=<file>` through `Application::run` (DEC-010): the complete output, the exit status and the tree.
 */
final class PhpSourceOptionTest extends TestCase
{
    private const SOURCE = "<?php\n\ndeclare(strict_types=1);\n";

    private const MIXED = "<html>\n<?php break; ?>\n</html>\n";

    private const TREE = ['src/a.php' => self::SOURCE, 'views/v.php' => self::SOURCE, 'views/page.tpl' => self::MIXED];

    /**
     * @param array<string, string> $tree
     * @param list<string> $arguments The arguments after `check --tool=tool`.
     *
     * @return array{int, string, string, bool} Status, standard output, standard error and whether the tree is unchanged.
     */
    private function cli(array $tree, array $arguments): array
    {
        $directory = $this->temporaryDirectory();
        foreach ($tree as $path => $contents) {
            if (str_ends_with((string) $path, '/')) {
                mkdir("$directory/$path", 0777, true);
                continue;
            }
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $contents);
        }
        file_put_contents($directory . '/tool', '');
        $out = '';
        $err = '';
        $application = new Application(
            static function (string $text) use (&$out): void {
                $out .= $text;
            },
            static function (string $text) use (&$err): void {
                $err .= $text;
            },
            static fn(string $executable): FixerRunner => FakeFixerRunner::rewriting([]),
            new PhpSyntaxValidator(),
        );
        $before = $this->snapshot($directory);
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $status = $application->run(array_merge(['check', '--tool=tool'], $arguments));
        } finally {
            chdir($previous === false ? '/' : $previous);
        }

        return [$status, $out, $err, $before === $this->snapshot($directory)];
    }

    private function snapshot(string $directory): string
    {
        $parts = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $item) {
            if ($item instanceof \SplFileInfo && $item->isFile()) {
                $parts[] = $item->getPathname() . ':' . sha1((string) file_get_contents($item->getPathname()));
            }
        }
        sort($parts);

        return implode("\n", $parts);
    }

    public function testTheDocumentedExampleIsUnresolvedAndTheSameTreeWithoutTheOptionIsNot(): void
    {
        [$status, $out, $err, $unchanged] = $this->cli(self::TREE, ['--php-source=views/page.tpl', 'src', 'views']);
        $expected = "per-cs-kit check\nroots: src views\nphp files captured: 2\nphp files examined: 2\nother files not examined: 1\nrequired checks executed: 8 of 8\n"
            . "UNRESOLVED PHP_SOURCE_NOT_SELECTED views/page.tpl The file is declared as PHP source (--php-source) but its name is not `.php`, so it was not examined.\n"
            . "RESULT UNRESOLVED exit=3 diagnostics=1\n";
        $this->assertSame(true, $out === $expected, 'the complete output: ' . json_encode($out, JSON_THROW_ON_ERROR));
        $this->assertSame([3, '', true], [$status, $err, $unchanged]);

        [$plainStatus, $plain] = $this->cli(self::TREE, ['src', 'views']);
        $this->assertSame(0, $plainStatus);
        $this->assertSame(true, str_ends_with($plain, "required checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n"), 'no declaration, no blanket claim');
    }

    public function testTheOptionMayStandAnywhereAndRepeat(): void
    {
        [, $first] = $this->cli(self::TREE, ['--php-source=views/page.tpl', 'src', 'views']);
        [, $middle] = $this->cli(self::TREE, ['src', '--php-source=views/page.tpl', 'views']);
        [, $last] = $this->cli(self::TREE, ['src', 'views', '--php-source=views/page.tpl', '--php-source=./views//page.tpl']);
        $this->assertSame(true, $first === $middle && $middle === $last, 'one identity, one finding');
    }

    public function testADeclarationThatIsNotAFileOfTheRootsIsAnExplicitError(): void
    {
        [$status, $out, $err, $unchanged] = $this->cli(self::TREE, ['--php-source=views/gone.tpl', 'src', 'views']);
        $expected = "per-cs-kit check\nroots: src views\nphp files captured: 2\nphp files examined: 0\nother files not examined: 1\nrequired checks executed: 0 of 8\n"
            . "UNRESOLVED INCOMPLETE_VERIFICATION - Required checks did not run: source-inventory, token-comparison, switch-case-verification, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane, php-syntax-validation.\n"
            . "ERROR PHP_SOURCE_DECLARATION_UNMATCHED views/gone.tpl The declared PHP source is not a regular file that the roots captured (it is outside the roots, absent, a directory, or an entry the inventory refused), so the declaration cannot be honoured.\n"
            . "RESULT ERROR exit=2 diagnostics=2\n";
        $this->assertSame(true, $out === $expected, 'the complete output: ' . json_encode($out, JSON_THROW_ON_ERROR));
        $this->assertSame([2, '', true], [$status, $err, $unchanged]);
    }

    private const UNMATCHED = 'The declared PHP source is not a regular file that the roots captured (it is outside the roots, absent, a directory, or an entry the inventory refused), so the declaration cannot be honoured.';

    private const INCOMPLETE = "UNRESOLVED INCOMPLETE_VERIFICATION - Required checks did not run: source-inventory, token-comparison, switch-case-verification, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane, php-syntax-validation.\n";

    public function testANumericNameIsAnExplicitErrorNeverACrash(): void
    {
        foreach ([['123', '123'], ['./123', '123'], ['-1', '-1'], ['0123', '0123']] as [$declared, $path]) {
            [$status, $out, $err] = $this->cli(self::TREE, ['--php-source=' . $declared, 'src', 'views']);
            $expected = "per-cs-kit check\nroots: src views\nphp files captured: 2\nphp files examined: 0\nother files not examined: 1\nrequired checks executed: 0 of 8\n"
                . self::INCOMPLETE . 'ERROR PHP_SOURCE_DECLARATION_UNMATCHED ' . $path . ' ' . self::UNMATCHED . "\nRESULT ERROR exit=2 diagnostics=2\n";
            $this->assertSame(true, $out === $expected, $declared . ': ' . json_encode($out, JSON_THROW_ON_ERROR));
            $this->assertSame([2, ''], [$status, $err], $declared);
        }
    }

    public function testADeclarationNamingAnEmptyRootIsAnErrorBesideTheEmptyRootFinding(): void
    {
        $tree = ['src/a.php' => self::SOURCE, 'views/' => ''];
        [$status, $out, $err, $unchanged] = $this->cli($tree, ['--php-source=views', 'src', 'views']);
        $expected = "per-cs-kit check\nroots: src views\nphp files captured: 1\nphp files examined: 0\nother files not examined: 0\nrequired checks executed: 0 of 8\n"
            . self::INCOMPLETE
            . "UNRESOLVED EMPTY_INVENTORY views The root contains no PHP source file, so nothing was examined.\n"
            . 'ERROR PHP_SOURCE_DECLARATION_UNMATCHED views ' . self::UNMATCHED . "\nRESULT ERROR exit=2 diagnostics=3\n";
        $this->assertSame(true, $out === $expected, 'the complete output: ' . json_encode($out, JSON_THROW_ON_ERROR));
        $this->assertSame([2, '', true], [$status, $err, $unchanged]);
    }

    public function testADeclarationRefusedAsGivenIsAUsageErrorOrARefusalBeforeAnythingIsExamined(): void
    {
        foreach (['/etc/hosts', '../x.tpl', 'a/../b.tpl'] as $path) {
            [$status, $out, $err] = $this->cli(self::TREE, ['--php-source=' . $path, 'src']);
            $this->assertSame(true, $status === 2 && $out === '', 'a usage error without a report: ' . $path);
            $this->assertSame(true, str_starts_with($err, 'per-cs-kit: The declared PHP source "' . $path . '" must be relative to the current directory and must not contain "..".'), $path . ': ' . json_encode($err, JSON_THROW_ON_ERROR));
        }
        foreach (['', 'phar://x.tpl', 'file://x.tpl'] as $path) {
            [$status, $out] = $this->cli(self::TREE, ['--php-source=' . $path, 'src']);
            $this->assertSame(2, $status, $path);
            $this->assertSame(true, str_contains($out, 'ERROR PHP_SOURCE_DECLARATION_REFUSED - The declared PHP source ' . json_encode($path, JSON_THROW_ON_ERROR) . ' is empty, contains a NUL byte or a parent segment, or is a stream-wrapper path.'), $path . ': ' . json_encode($out, JSON_THROW_ON_ERROR));
            $this->assertSame(true, str_contains($out, "php files captured: 0\nphp files examined: 0\n") && str_contains($out, 'required checks executed: 0 of 8'), $path);
        }
    }

    public function testRecordFindingsSurviveEveryEarlyReturn(): void
    {
        // The records are parsed before the run: a refusal or an overlap that stops it early must not drop what was already found.
        $tree = self::TREE + ['records.txt' => "garbage line\n"];
        $cases = [
            'a refused declaration' => [['--records=records.txt', '--php-source=phar://x.tpl', 'src'], 'PHP_SOURCE_DECLARATION_REFUSED'],
            'a refused root' => [['--records=records.txt', 'src', 'phar://x'], 'ROOT_PATH_REFUSED'],
            'overlapping roots' => [['--records=records.txt', 'src', 'src/sub'], 'ROOT_OVERLAP'],
        ];
        foreach ($cases as $label => [$arguments, $code]) {
            [$status, $out] = $this->cli($tree, $arguments);
            $this->assertSame(2, $status, $label);
            $this->assertSame(1, substr_count($out, 'ERROR RECORD_MALFORMED'), $label . ': the record finding is kept once: ' . json_encode($out, JSON_THROW_ON_ERROR));
            $this->assertSame(1, substr_count($out, 'ERROR ' . $code . ' '), $label . ': the refusal is reported once');
            $this->assertSame(true, str_contains($out, "php files captured: 0\nphp files examined: 0\n") && str_contains($out, 'required checks executed: 0 of 8'), $label);
            $this->assertSame(true, str_ends_with($out, 'exit=2 diagnostics=3' . "\n"), $label . ': two errors and the incompleteness finding: ' . json_encode($out, JSON_THROW_ON_ERROR));
        }
    }

    public function testDistinctDeclarationsKeepDistinctIdentitiesInTheReport(): void
    {
        // `.` normalises to the empty path and `-` is the report's own location sentinel: three different inputs, three different lines.
        [$status, $out] = $this->cli(self::TREE, ['--php-source=.', '--php-source=-', '--php-source=views/gone.tpl', 'src', 'views']);
        $this->assertSame(2, $status);
        $lines = array_values(array_filter(explode("\n", $out), static fn(string $line): bool => str_starts_with($line, 'ERROR PHP_SOURCE_DECLARATION_UNMATCHED ')));
        $paths = array_map(static fn(string $line): string => explode(' ', $line, 4)[2], $lines);
        sort($paths, SORT_STRING);
        $this->assertSame(['.', '\\x2D', 'views/gone.tpl'], $paths, json_encode($out, JSON_THROW_ON_ERROR));
        $this->assertSame(3, count(array_unique($lines)));
    }

    public function testDistinctInvalidBytesInRefusedArgumentsStayDistinct(): void
    {
        $message = ' is empty, contains a NUL byte or a parent segment, or is a stream-wrapper path.';
        [$status, $out] = $this->cli(self::TREE, ["--php-source=phar://\xFF", "--php-source=phar://\xFE", "src\xFF//", 'src', 'views']);
        $this->assertSame(2, $status);
        $this->assertSame(true, str_contains($out, 'ERROR PHP_SOURCE_DECLARATION_REFUSED - The declared PHP source "phar://\\xFF"' . $message . "\n"), json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        $this->assertSame(true, str_contains($out, 'ERROR PHP_SOURCE_DECLARATION_REFUSED - The declared PHP source "phar://\\xFE"' . $message . "\n"));
        $this->assertSame(false, str_contains($out, "\u{fffd}") || str_contains($out, 'ufffd'), 'no substitution character');
        [, $roots] = $this->cli(self::TREE, ["\xFF//", "\xFE//"]);
        $this->assertSame(false, str_contains($roots, 'ufffd'), 'no substitution in a refused root either');
    }

    public function testTheUsageNamesTheOptionAndItsNonSuccessResult(): void
    {
        [, , $err] = $this->cli([], ['--unknown']);
        $this->assertSame(true, str_contains($err, '--php-source=<file>') && str_contains($err, 'reported as unresolved (exit 3)'), json_encode($err, JSON_THROW_ON_ERROR));
    }
}
