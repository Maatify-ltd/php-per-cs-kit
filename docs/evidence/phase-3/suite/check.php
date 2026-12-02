<?php

declare(strict_types=1);

/** @param non-empty-list<string> $command */
function runStyleCommand(array $command, string $directory): int
{
    $log = tmpfile();
    if ($log === false) {
        throw new RuntimeException('Unable to create a verification log.');
    }

    try {
        $process = proc_open($command, [0 => STDIN, 1 => $log, 2 => ['redirect', 1]], $pipes, $directory);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start the verification command.');
        }

        $result = proc_close($process);
        rewind($log);
        stream_copy_to_stream($log, STDOUT);

        return $result;
    } finally {
        fclose($log);
    }
}

/**
 * A fixture whose `requires` version is above the running interpreter cannot be parsed or injected.
 * The numeric release is compared so that a pre-release such as 8.5.0RC4 counts as 8.5.0.
 */
function isSupported(array $fixture): bool
{
    $running = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;

    return !isset($fixture['requires']) || version_compare($running, $fixture['requires'], '>=');
}

/**
 * Reports whether every fixture was covered. Validation never runs a command, so only a FULL run
 * through the verification command is release qualification.
 *
 * @param list<string> $skipped
 */
function finish(int $total, array $skipped, bool $strict, bool $validateOnly): void
{
    $what = $validateOnly
        ? 'validated on PHP %s (validation only; no verification command was run)'
        : 'exercised through the verification command on PHP %s';
    if ($skipped === []) {
        printf("FULL: %d of %d fixtures {$what}.\n", $total, $total, PHP_VERSION);
        exit(0);
    }

    printf(
        "PARTIAL: %d of %d fixtures {$what}; %d skipped. Not valid as release qualification.\n",
        $total - count($skipped),
        $total,
        PHP_VERSION,
        count($skipped),
    );
    if ($strict) {
        fwrite(
            STDERR,
            '--strict requires every fixture to be parsed and exercised; '
            . "use a PHP version that satisfies every `requires`.\n",
        );
        exit(1);
    }
    exit(0);
}

// `--strict` belongs to the runner. It may appear anywhere before the `--` command separator, and
// every occurrence there is removed; the verification command after `--` is passed through unchanged.
$separator = array_search('--', $argv, true);
$runnerArguments = $separator === false ? $argv : array_slice($argv, 0, $separator);
$commandArguments = $separator === false ? [] : array_slice($argv, $separator);
$strict = in_array('--strict', $runnerArguments, true);
$argv = array_merge(
    array_values(array_filter($runnerArguments, static fn(string $argument): bool => $argument !== '--strict')),
    $commandArguments,
);
$argc = count($argv);

try {
    $fixtures = require __DIR__ . '/fixtures.php';
    $outcomes = [];
    $exercisedOutcomes = [];
    $skipped = [];
    foreach ($fixtures as $id => $fixture) {
        if (preg_match('/\A[a-z]+(?:-[a-z]+)*\z/', $id) !== 1 || !is_bool($fixture['passes'] ?? null)) {
            throw new RuntimeException("Fixture {$id} has an invalid identifier or expected result.");
        }
        if (preg_match('/\A[1-9][0-9]*(?:\.[1-9][0-9]*)?\z/', $fixture['rule'] ?? '') !== 1) {
            throw new RuntimeException("Fixture {$id} must name the PER-CS 3.1 section it exercises.");
        }
        if (isset($fixture['requires']) && preg_match('/\A\d+\.\d+\.\d+\z/', $fixture['requires']) !== 1) {
            throw new RuntimeException("Fixture {$id} has an invalid PHP version requirement.");
        }

        $outcomes[(int) $fixture['passes']] = true;
        if (!isSupported($fixture)) {
            $skipped[] = $id;
            continue;
        }
        $exercisedOutcomes[(int) $fixture['passes']] = true;
        $tokens = PhpToken::tokenize($fixture['source'], TOKEN_PARSE);
        if (!str_ends_with($fixture['source'], "\n")) {
            throw new RuntimeException("Fixture {$id} is missing its final newline.");
        }
        if (isset($fixture['review'])) {
            $review = $fixture['review'];
            $lines = explode("\n", $fixture['source']);
            if (trim($lines[$review['line'] - 1] ?? '') !== $review['case']
                || !in_array('// ' . $review['comment'], array_column($tokens, 'text'), true)
            ) {
                throw new RuntimeException("Fixture {$id} does not match its review context.");
            }
        }
    }

    if (count($outcomes) !== 2) {
        throw new RuntimeException('The suite must contain acceptance and rejection cases.');
    }
    if (count($exercisedOutcomes) !== 2) {
        throw new RuntimeException(
            'The fixtures this PHP version can parse must include acceptance and rejection cases.',
        );
    }

    if ($argv === [$argv[0], '--validate']) {
        printf("Validated %d PER-CS conformance fixtures.\n", count($fixtures) - count($skipped));
        foreach ($skipped as $id) {
            printf("SKIP %s (requires PHP %s; running %s)\n", $id, $fixtures[$id]['requires'], PHP_VERSION);
        }
        finish(count($fixtures), $skipped, $strict, true);
    }

    if ($argc < 6 || $argv[4] !== '--') {
        throw new InvalidArgumentException(
            'Usage: php check.php [--strict] CHECKOUT FIXTURE_DIRECTORY REJECTION_EXIT_CODES -- COMMAND [ARG ...]',
        );
    }

    [$script, $checkoutArgument, $directoryArgument, $rejectionArgument] = $argv;
    $checkout = realpath($checkoutArgument);
    $fixtureDirectory = $checkout === false ? false : realpath($checkout . '/' . $directoryArgument);
    if ($checkout === false || $fixtureDirectory === false || !is_dir($fixtureDirectory)
        || !str_starts_with($fixtureDirectory, $checkout . DIRECTORY_SEPARATOR)
    ) {
        throw new InvalidArgumentException(
            'Fixture directory must be an existing subdirectory of the disposable checkout.',
        );
    }

    if (preg_match('/\A[1-9][0-9]*(?:,[1-9][0-9]*)*\z/', $rejectionArgument) !== 1) {
        throw new InvalidArgumentException('Specify comma-separated nonzero exit codes used for style violations.');
    }
    $rejectionCodes = array_map('intval', explode(',', $rejectionArgument));
    $command = array_slice($argv, 5);

    // A strict run that cannot exercise every fixture fails before running the verification command.
    if ($strict && $skipped !== []) {
        printf(
            "PARTIAL: only %d of %d fixtures can be parsed on PHP %s; %d would be skipped. No fixture was run.\n",
            count($fixtures) - count($skipped),
            count($fixtures),
            PHP_VERSION,
            count($skipped),
        );
        throw new RuntimeException(
            '--strict requires every fixture to be parsed and exercised; '
            . 'use a PHP version that satisfies every `requires`.',
        );
    }

    if (runStyleCommand($command, $checkout) !== 0) {
        throw new RuntimeException('The verification command must pass in the checkout before injecting fixtures.');
    }

    foreach ($fixtures as $id => $fixture) {
        if (!isSupported($fixture)) {
            printf("SKIP %s (requires PHP %s; running %s)\n", $id, $fixture['requires'], PHP_VERSION);
            continue;
        }
        $name = $fixtureDirectory . '/per-cs-fixture-' . $id . '.php';
        $handle = @fopen($name, 'xb');
        if ($handle === false) {
            throw new RuntimeException("Cannot create fixture {$name} without overwriting an existing file.");
        }

        try {
            try {
                if (fwrite($handle, $fixture['source']) !== strlen($fixture['source'])) {
                    throw new RuntimeException("Could not write fixture {$id}.");
                }
            } finally {
                fclose($handle);
            }
            $result = runStyleCommand($command, $checkout);
            if (file_get_contents($name) !== $fixture['source']) {
                throw new RuntimeException("The verification command modified fixture {$id}.");
            }
        } finally {
            if (is_file($name)) {
                unlink($name);
            }
        }

        $matches = $fixture['passes'] ? $result === 0 : in_array($result, $rejectionCodes, true);
        if (!$matches) {
            $expected = $fixture['passes'] ? 'accept' : 'reject';
            throw new RuntimeException(
                "Expected the verification command to {$expected} {$id}; received exit {$result}.",
            );
        }

        printf("PASS %s (exit %d)\n", $id, $result);
    }

    finish(count($fixtures), $skipped, $strict, false);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
