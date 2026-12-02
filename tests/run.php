<?php

declare(strict_types=1);

use Maatify\PerCsKit\Tests\AssertionFailed;
use Maatify\PerCsKit\Tests\SkippedTest;
use Maatify\PerCsKit\Tests\TemporaryDirectories;
use Maatify\PerCsKit\Tests\TestCase;

require __DIR__ . '/bootstrap.php';

// Runs every tests/Unit/*Test.php class. A skipped test (missing prerequisite) is reported as SKIP and never counted as
// a pass. Exit 0 only when at least one test passed and none failed. With PER_CS_KIT_REQUIRE_NO_SKIPS=1, the setting of
// a qualification environment, any skip also fails the run.
$passed = 0;
$failed = 0;
$skipped = 0;
$files = glob(__DIR__ . '/Unit/*Test.php') ?: [];
sort($files, SORT_STRING);
foreach ($files as $file) {
    $class = 'Maatify\\PerCsKit\\Tests\\Unit\\' . basename($file, '.php');
    $test = new $class();
    if (!$test instanceof TestCase) {
        fwrite(STDERR, "FAIL $class is not a TestCase\n");
        exit(1);
    }
    $methods = array_filter(get_class_methods($test), static fn(string $name): bool => str_starts_with($name, 'test'));
    sort($methods, SORT_STRING);
    foreach ($methods as $method) {
        try {
            $test->$method();
            $passed++;
            echo "PASS $class::$method\n";
        } catch (SkippedTest $skip) {
            $skipped++;
            echo "SKIP $class::$method: " . $skip->getMessage() . "\n";
        } catch (AssertionFailed $failure) {
            $failed++;
            echo "FAIL $class::$method: " . $failure->getMessage() . "\n";
        } catch (Throwable $throwable) {
            // A test that breaks instead of asserting (a type error, a missing class, a parse error) is a failure too, but it
            // is reported as ERROR so that the mutation runner can tell a changed decision from a broken program.
            $failed++;
            echo "ERROR $class::$method: " . get_class($throwable) . ': ' . $throwable->getMessage() . "\n";
        }
    }
}
TemporaryDirectories::cleanUp();
echo "tests: $passed passed, $failed failed, $skipped skipped\n";
$requireNoSkips = getenv('PER_CS_KIT_REQUIRE_NO_SKIPS') === '1';
if ($skipped > 0 && $requireNoSkips) {
    echo "FAIL: $skipped test(s) skipped while PER_CS_KIT_REQUIRE_NO_SKIPS=1; the qualification environment must provide every prerequisite\n";
}
exit($failed === 0 && $passed > 0 && !($skipped > 0 && $requireNoSkips) ? 0 : 1);
