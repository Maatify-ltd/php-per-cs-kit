<?php

declare(strict_types=1);

// Token-based report of the constructs in this repository's own PHP whose PER-CS 3.1 obligations the raw
// @PER-CS3x0 preset cannot verify: `switch` (no_break_comment false positive and the two case false negatives),
// attributes (class_definition and method_argument_space false positives), anonymous classes, the pipe operator and
// `yield from` (false negatives). It uses the engine tokenizer on every maintained PHP file, so strings and comments
// that only mention a construct are never counted. Exit 0: none occurs. Exit 1: a construct occurs and its
// obligation is not mechanically verified yet (the run must not be read as compliant). Exit 2: an input problem.
// Usage: php scripts/report-own-source-constructs.php <repository root>
$root = $argv[1] ?? '';
if ($root === '' || !is_dir($root)) {
    fwrite(STDERR, "usage: report-own-source-constructs.php <repository root>\n");
    exit(2);
}

$files = [];
foreach (['src', 'tests', 'scripts'] as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if ($item instanceof SplFileInfo && $item->isFile() && str_ends_with($item->getFilename(), '.php')) {
            $files[] = $item->getPathname();
        }
    }
}
sort($files, SORT_STRING);
if ($files === []) {
    fwrite(STDERR, "no PHP files found: nothing was examined\n");
    exit(2);
}

$found = [];
foreach ($files as $file) {
    $contents = file_get_contents($file);
    if ($contents === false) {
        fwrite(STDERR, "cannot read $file\n");
        exit(2);
    }
    try {
        $tokens = PhpToken::tokenize($contents, TOKEN_PARSE);
    } catch (ParseError $error) {
        fwrite(STDERR, sprintf("PHP %s cannot parse %s: %s\n", PHP_VERSION, $file, $error->getMessage()));
        exit(2);
    }
    $significant = array_values(array_filter($tokens, static fn(PhpToken $token): bool => !$token->isIgnorable()));
    $relative = substr($file, strlen($root) + 1);
    foreach ($significant as $index => $token) {
        $next = $significant[$index + 1] ?? null;
        $construct = match (true) {
            $token->is(T_SWITCH) => 'switch',
            $token->is(T_ATTRIBUTE) => 'attribute',
            $token->is(T_YIELD_FROM) => 'yield from',
            $token->is(T_NEW) && $next !== null && $next->is(T_CLASS) => 'anonymous class',
            $token->text === '|>' || ($token->text === '|' && $next !== null && $next->text === '>' && $next->pos === $token->pos + 1) => 'pipe operator',
            default => null,
        };
        if ($construct !== null) {
            $found[] = sprintf('%s:%d %s', $relative, $token->line, $construct);
        }
    }
}

printf("examined %d PHP files\n", count($files));
if ($found === []) {
    echo "none of: switch, attribute, anonymous class, pipe operator, yield from\n";
    exit(0);
}
foreach ($found as $line) {
    echo "FOUND $line\n";
}
fwrite(STDERR, "FAIL: constructs with unverified obligations occur; no mechanical coverage exists for them yet\n");
exit(1);
