<?php

declare(strict_types=1);

// Real-tool integration of strategy B (DEC-009). Run by scripts/lane-checks/php-cs-fixer.sh with the isolated tool's
// executable as the only argument; there is no environment override. It proves what the scripted-tool unit tests cannot:
// the generated per-lane configuration selects the preset's own resolved rules, the real tool's rewrites of the two displaced
// rules are accounted exactly, the original bytes and the tool root are never written, results are deterministic, and every
// tool, coverage and tree failure is an Error. The fixtures below are strings; this file contains none of the constructs
// that the own-source report refuses.
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Source\SourceInventory;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\ProcessFixerRunner;
use Maatify\PerCsKit\StrategyB\StrategyBLane;
use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Token\SourceTokenizer;

require dirname(__DIR__, 2) . '/tests/bootstrap.php';

$tool = $argv[1] ?? '';
if ($tool === '' || !is_file($tool)) {
    fwrite(STDERR, "usage: integration-strategy-b.php <tool executable>\n");
    exit(2);
}
$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$condition) {
        $failures++;
    }
};
$run = static function (FixerLane $lane, array $files, ?string $binary = null) use ($tool): array {
    $result = (new StrategyBLane(new ProcessFixerRunner($binary ?? $tool)))->verify($lane, $files);

    return [$result, array_map(static fn($d): string => $d->code, $result->diagnostics)];
};

// 1. The generated configuration selects exactly the preset's own resolved rules.
$rulesOf = static function (FixerLane $lane) use ($tool): array {
    $dir = sys_get_temp_dir() . '/per-cs-kit-cfg-' . bin2hex(random_bytes(6));
    mkdir($dir . '/copy', 0700, true);
    file_put_contents($dir . '/config.php', ProcessFixerRunner::configuration($lane));
    $php = '$c = require ' . var_export($dir . '/config.php', true) . '; echo json_encode($c->getRules());';
    $autoload = dirname($tool, 2) . '/autoload.php';
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export($autoload, true) . ';' . $php));
    @unlink($dir . '/config.php');
    @rmdir($dir . '/copy');
    @rmdir($dir);
    $rules = json_decode($out, true);

    return is_array($rules) ? $rules : [];
};
$presetOut = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export(dirname($tool, 2) . '/autoload.php', true) . '; echo json_encode((new PhpCsFixer\RuleSet\RuleSet(["@PER-CS3x0" => true]))->getRules());'));
$preset = json_decode($presetOut, true);
$check(is_array($preset) && count($preset) > 50, 'the installed preset resolves its rules');
$class = $rulesOf(FixerLane::ClassDefinition);
$method = $rulesOf(FixerLane::MethodArgumentSpace);
$others = $rulesOf(FixerLane::OtherRules);
$check(is_array($preset) && $class === ['class_definition' => $preset['class_definition']], 'class_definition lane runs the preset rule alone with its resolved options');
$check(is_array($preset) && $method === ['method_argument_space' => $preset['method_argument_space']], 'method_argument_space lane runs the preset rule alone with its resolved options');
$check(is_array($preset) && $others === array_diff_key($preset, array_flip(FixerLane::DISPLACED_RULES)), 'the base component is the preset without exactly the three displaced rules');
$check(is_array($preset) && count($others) + 3 === count($preset), 'the three displaced rules are all present in the preset');

// 2. Real rewrites of the two displaced rules are accounted exactly.
$anon = "<?php\n\$o = new #[Marker(\n    name: 1,\n)] class {};\n";
$params = "<?php\n\nfunction f(\n    int \$a,\n\n    #[M(2)]\n    int \$b,\n): void {}\n";
[$r, $codes] = $run(FixerLane::ClassDefinition, [new SourceFile('anon.php', $anon)]);
$check($r->outcome() === Outcome::Accepted && $r->changedFiles === 1 && $r->acceptedEdits > 0, 'class_definition: the real anonymous-class attribute join is accounted and accepted');
[$r, $codes] = $run(FixerLane::MethodArgumentSpace, [new SourceFile('params.php', $params)]);
$check($r->outcome() === Outcome::Accepted && $r->changedFiles === 1 && $r->acceptedEdits === 1, 'method_argument_space: the real blank-line deletion is accounted and accepted');
$twoRules = $anon . "function g(\n    int \$a,\n\n    #[M(2)]\n    int \$b,\n): void {}\n";
[$r] = $run(FixerLane::ClassDefinition, [new SourceFile('both.php', $twoRules)]);
$check($r->outcome() === Outcome::Accepted, 'each rule runs alone: the other rule\'s construct in the same file is not rewritten by this lane');

// 3. An edit outside both patterns stays a violation (the real tool also rewrites a one-line attribute onto its own line).
$inline = "<?php\n\nfunction f(\n    int \$a,\n    #[M(2)] int \$b,\n): void {}\n";
[$r, $codes] = $run(FixerLane::MethodArgumentSpace, [new SourceFile('inline.php', $inline)]);
$check($r->outcome() === Outcome::Violation && in_array('STRATEGY_B_UNCLASSIFIED_EDIT', $codes, true), 'method_argument_space: an inline parameter attribute edit is not a permitted pattern');
$mixed = $params . "\$x = new #[Marker(\n    name: 1,\n)] class {};\nfunction h(\n    int \$a,\n    #[M(2)] int \$b,\n): void {}\n";
[$r, $codes] = $run(FixerLane::MethodArgumentSpace, [new SourceFile('mixed.php', $mixed)]);
$check($r->outcome() === Outcome::Violation && $r->acceptedEdits === 1, 'a mixed file: the permitted deletion is accounted, the extra edit is not excused');

// 4. Witness 1: a join inside a multi-line string literal of an attribute is never accepted by the production lane.
$witness = "<?php\n\$o = new #[Marker('a\nb')] class {};\n";
[$r, $codes] = $run(FixerLane::ClassDefinition, [new SourceFile('witness1.php', $witness)]);
$check($r->outcome() === Outcome::Accepted && $r->changedFiles === 0, 'witness 1: the real rule does not alter the string bytes, so there is nothing to excuse');

// 5. A later file's violation is not hidden by earlier accepted files.
[$r, $codes] = $run(FixerLane::MethodArgumentSpace, [new SourceFile('a.php', $params), new SourceFile('b.php', "<?php\n"), new SourceFile('c.php', $inline)]);
$check($r->outcome() === Outcome::Violation && $r->diagnostics[0]->path === 'c.php' && $r->acceptedEdits === 1, 'multiple files: the later file\'s violation decides, the earlier file\'s edit is accounted');

// 6. Determinism and untouched inputs.
$files = [new SourceFile('anon.php', $anon), new SourceFile('params.php', $params)];
$digestBefore = hash('sha256', serialize($files));
[$first] = $run(FixerLane::ClassDefinition, $files);
[$second] = $run(FixerLane::ClassDefinition, $files);
$check($first->diagnostics === $second->diagnostics && $first->acceptedEdits === $second->acceptedEdits, 'two real runs give the same result');
$check($digestBefore === hash('sha256', serialize($files)), 'the captured original bytes are unchanged by the run');

// 7. The base component over the kit's own source: no difference, every file examined.
$root = dirname(__DIR__, 2);
$inventory = SourceInventory::collect($root . '/src');
$digest = static fn(): string => hash('sha256', implode("\n", array_map(static fn(SourceFile $f): string => $f->path . "\0" . $f->contents, SourceInventory::collect($root . '/src')->files)));
$sourceBefore = $digest();
foreach (FixerLane::cases() as $lane) {
    [$r, $codes] = $run($lane, $inventory->files);
    $check($r->outcome() === Outcome::Accepted && $r->examined === count($inventory->files) && $r->changedFiles === 0, $lane->value . ' over the kit\'s own src (' . count($inventory->files) . ' files): accepted, no change');
}
$check($sourceBefore === $digest(), 'the checkout\'s own source tree is unchanged');

// 7b. The central suite 2.0.0 fixtures of the displaced rules, executed directly (not recreated) through the three components
// and the supplemental checks: each outcome must equal the fixture's `passes` flag. The full 28-fixture composed run is a later unit.
$suite = require $root . '/docs/evidence/phase-3/suite/fixtures.php';
$directFixtures = ['parameter-attribute-blank-line', 'parameter-attribute-inline-multiline', 'anonymous-class-attribute', 'anonymous-class-multiline-attribute', 'anonymous-class-attribute-same-line'];
$directFiles = [];
foreach ($directFixtures as $name) {
    if (!isset($suite[$name])) {
        $check(false, 'the central suite has the fixture ' . $name);
        continue;
    }
    $directFiles[$name] = new SourceFile($name . '.php', $suite[$name]['source']);
}
$worst = [];
foreach (FixerLane::cases() as $lane) {
    $result = (new StrategyBLane(new ProcessFixerRunner($tool)))->verify($lane, array_values($directFiles));
    foreach ($result->diagnostics as $diagnostic) {
        $worst[basename($diagnostic->path, '.php')][] = $lane->value . ':' . $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
    $check($result->examined === count($directFiles), $lane->value . ' lane examined all ' . count($directFiles) . ' central fixtures');
}
foreach ($directFiles as $name => $file) {
    $parsed = Maatify\PerCsKit\Token\SourceTokenizer::parse($file)->source;
    foreach ($parsed === null ? [] : Maatify\PerCsKit\Supplemental\SupplementalChecker::check($parsed) as $diagnostic) {
        $worst[$name][] = 'supplemental:' . $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
    $found = $worst[$name] ?? [];
    $passes = $suite[$name]['passes'];
    $check($passes ? $found === [] : ($found !== [] && !array_filter($found, static fn(string $f): bool => str_contains($f, ':Error:') || str_contains($f, ':Unresolved:'))), 'central fixture ' . $name . ' (' . ($passes ? 'passes' : 'fails') . '): ' . ($found === [] ? 'accepted' : implode(' ', $found)));
}

// 8. Tool failures, coverage and tree problems are errors, with their own codes.
$tmp = sys_get_temp_dir() . '/per-cs-kit-fake-tool-' . bin2hex(random_bytes(6));
mkdir($tmp, 0700, true);
$fake = static function (string $name, string $body) use ($tmp): string {
    $path = $tmp . '/' . $name . '.php';
    file_put_contents($path, "<?php\n" . $body);

    return $path;
};
$one = [new SourceFile('a.php', $anon)];
$cases = [
    ['STRATEGY_B_TOOL_MISSING', $tmp . '/absent.php'],
    ['STRATEGY_B_TOOL_FAILED', $fake('exit64', 'exit(64);')],
    ['STRATEGY_B_COVERAGE_MISMATCH', $fake('extra-listing', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n\'./copy/b.php\'\n"; } exit(0);')],
    ['STRATEGY_B_COVERAGE_MISMATCH', $fake('empty-listing', 'exit(0);')],
    ['STRATEGY_B_COVERAGE_MISMATCH', $fake('odd-listing', 'if ($argv[1] === "list-files") { echo "copy/a.php\n"; } exit(0);')],
    ['STRATEGY_B_TREE_CHANGED', $fake('adds', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } file_put_contents(getcwd() . "/copy/b.php", "<?php\n"); exit(0);')],
    ['STRATEGY_B_TREE_CHANGED', $fake('removes', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } unlink(getcwd() . "/copy/a.php"); exit(0);')],
    ['STRATEGY_B_TREE_CHANGED', $fake('symlink', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } unlink(getcwd() . "/copy/a.php"); symlink("/etc/hosts", getcwd() . "/copy/a.php"); exit(0);')],
    ['STRATEGY_B_TREE_CHANGED', $fake('special', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } posix_mkfifo(getcwd() . "/copy/pipe", 0600); exit(0);')],
    ['STRATEGY_B_REWRITE_UNPARSABLE', $fake('breaks-syntax', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } file_put_contents(getcwd() . "/copy/a.php", "<?php\n\$x = (;\n"); exit(0);')],
    ['STRATEGY_B_TOKEN_DIFFERENCE', $fake('changes-code', 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } file_put_contents(getcwd() . "/copy/a.php", "<?php\n\$o = new #[Marker(name: 2)] class {};\n"); exit(0);')],
];
foreach ($cases as [$expected, $binary]) {
    [$r, $codes] = $run(FixerLane::ClassDefinition, $one, $binary);
    $expectedOutcome = $expected === 'STRATEGY_B_TOKEN_DIFFERENCE' ? Outcome::Violation : Outcome::Error;
    $check($codes === [$expected] && $r->outcome() === $expectedOutcome, 'failure control ' . basename($binary, '.php') . ' is ' . $expected . ' (never an accept)');
}
$listing = 'if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } ';
$laneWith = static fn(ProcessFixerRunner $runner): array => (static function () use ($runner, $one): array {
    $result = (new StrategyBLane($runner))->verify(FixerLane::ClassDefinition, $one);

    return [$result, array_map(static fn($d): string => $d->code, $result->diagnostics)];
})();
$controls = [
    ['STRATEGY_B_TOOL_TIMEOUT', new ProcessFixerRunner($fake('sleeps', 'if ($argv[1] === "list-files") { sleep(10); } exit(0);'), 1)],
    ['STRATEGY_B_TOOL_START_FAILED', new ProcessFixerRunner($fake('noop', 'exit(0);'), 5, null, $tmp . '/no-such-php')],
    ['STRATEGY_B_WORKSPACE_FAILED', new ProcessFixerRunner($fake('noop2', 'exit(0);'), 5, $tmp . '/noop.php/not-a-directory')],
    ['STRATEGY_B_TREE_CHANGED', new ProcessFixerRunner($fake('root-symlink', $listing . 'rename(getcwd() . "/copy", getcwd() . "/copy-real"); symlink(getcwd() . "/copy-real", getcwd() . "/copy"); exit(0);'))],
    ['STRATEGY_B_TREE_CHANGED', new ProcessFixerRunner($fake('root-replaced', $listing . '$c = getcwd(); mkdir($c . "/copy2"); copy($c . "/copy/a.php", $c . "/copy2/a.php"); rename($c . "/copy", $c . "/copy-old"); rename($c . "/copy2", $c . "/copy"); exit(0);'))],
];
if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
    $controls[] = ['STRATEGY_B_TREE_UNREADABLE', new ProcessFixerRunner($fake('unreadable', $listing . '$c = getcwd(); mkdir($c . "/copy/locked"); chmod($c . "/copy/locked", 0); exit(0);'))];
} else {
    echo "NOTE the unreadable-directory control is not exercised: it needs a non-root user\n";
}
foreach ($controls as [$expected, $runner]) {
    [$r, $codes] = $laneWith($runner);
    $check($codes === [$expected] && $r->outcome() === Outcome::Error, 'failure control ' . $expected . ' (' . count($codes) . ' diagnostic) is an Error, never an accept');
}
$guard = $fake('env-probe', $listing . 'exit(getenv("PHP_CS_FIXER_IGNORE_ENV") === false ? 0 : 77);');
putenv('PHP_CS_FIXER_IGNORE_ENV=1');
[$r, $codes] = $laneWith(new ProcessFixerRunner($guard));
$check($codes === [] && $r->outcome() === Outcome::Accepted, 'an inherited PHP_CS_FIXER_IGNORE_ENV never reaches the tool process');
[$r] = $run(FixerLane::ClassDefinition, $one);
$check($r->outcome() === Outcome::Accepted && $r->changedFiles === 1, 'the real tool still runs with its normal environment when the override is present in the caller');
putenv('PHP_CS_FIXER_IGNORE_ENV');
$check(getenv('PHP_CS_FIXER_IGNORE_ENV') === false, 'the control restored the caller environment');
[$r, $codes] = $run(FixerLane::ClassDefinition, [new SourceFile("a\tb.php", "<?php\n")]);
$check($codes === ['STRATEGY_B_PATH_REFUSED'], 'a path with a control character is refused');
[$r, $codes] = $run(FixerLane::ClassDefinition, [new SourceFile('a.php', $anon), new SourceFile('a.php', $anon)]);
$check($codes === ['STRATEGY_B_PATH_REFUSED'], 'a path given twice is refused');
$unsafe = [new SourceFile('../escape.php', "<?php\n")];
[$r, $codes] = $run(FixerLane::ClassDefinition, $unsafe);
$check($codes === ['STRATEGY_B_PATH_REFUSED'] && $r->outcome() === Outcome::Error, 'a traversal path is refused before any write');
$check(!file_exists(sys_get_temp_dir() . '/escape.php'), 'no file was written outside the disposable workspace');
shell_exec('rm -rf ' . escapeshellarg($tmp));

// 5. Paired inputs for the PER-CS 3.1 obligations that the preset does not verify (sections 8, 9, 11 and 12). Each variant is
// otherwise conformant (strict_types header, the fixer's own `class {};` body) so that the only finding is the obligation
// under test. The last column says what the real lanes are asserted to do: true = all three accept it (only the supplemental
// checker reports exactly the expected codes); 'tool' = the real class_definition rule rewrites it outside the approved join and
// the lane rejects it; 'any' = the supplemental codes are asserted and the outcome of each real lane is only printed (INFO) for
// the record, no acceptance is claimed (the preset itself reports some of these shapes, such as a second parameter-attribute
// block indented differently). The 8-space anonymous-class variant is also rewritten by an indentation rule of the base
// component: a second, correct finding of another rule, so only the supplemental code is asserted for it (false).
$header = "<?php\n\ndeclare(strict_types=1);\n\n";
$gen = "function g(): iterable\n{\n";
$paired = [
    ['conformant anonymous class', "\$o = new\n    #[A]\n    class {};\n", [], true],
    ['two attribute blocks on separate lines', "\$o = new\n    #[A]\n    #[B]\n    class {};\n", [], true],
    ['attribute on the new line', "\$o = new #[A]\n    class {};\n", ['ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE'], true],
    ['attribute not on the next line', "\$o = new\n\n    #[A]\n    class {};\n", ['ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE'], true],
    ['attribute indented twice', "\$o = new\n        #[A]\n        class {};\n", ['ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], false],
    ['class keyword on the attribute line', "\$o = new\n    #[A] class {};\n", ['ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], true],
    ['two attribute blocks on one line', "\$o = new\n    #[A] #[B]\n    class {};\n", ['ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE'], true],
    ['blank line between attribute blocks', "\$o = new\n    #[A]\n\n    #[B]\n    class {};\n", ['ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE'], true],
    ['declaration indented differently from the attribute', "\$o = new\n    #[A]\nclass {};\n", ['ANONYMOUS_CLASS_DECLARATION_INDENT'], true],
    ['ordinary comment between attribute blocks', "\$o = new\n    #[A]\n    // note\n    #[B]\n    class {};\n", [], true],
    ['comment and attribute sharing a line at the indentation of the line', "\$o = new\n    /* note */ #[A]\n    class {};\n", ['ATTRIBUTE_NOT_OWN_LINE'], 'tool'],
    ['comment and attribute sharing a line, not indented', "\$o = new\n/* note */ #[A]\nclass {};\n", ['ANONYMOUS_CLASS_ATTRIBUTE_INDENT', 'ATTRIBUTE_NOT_OWN_LINE'], 'tool'],
    ['docblock between two attribute blocks of an anonymous class', "\$o = new\n    #[A]\n    /** Doc. */\n    #[B]\n    class {};\n", ['ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], true],
    ['docblock after the attribute of an anonymous class', "\$o = new\n    #[A]\n    /** Doc. */\n    class {};\n", ['ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], true],
    ['docblock before the assignment of an anonymous class', "/** Doc. */\n\$o = new\n    #[A]\n    #[B]\n    class {};\n", [], true],
    ['blank line between the docblock before the assignment and the attributes of an anonymous class', "/** Doc. */\n\n\$o = new\n    #[A]\n    class {};\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['no blank line between the docblock before the assignment and the attributes of an anonymous class', "/** Doc. */\n\$o = new\n    #[A]\n    class {};\n", [], true],
    ['blank line between a docblock directly before new and the attributes of an anonymous class', "\$o = /** Doc. */\n\nnew\n    #[A]\n    class {};\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['ordinary comment between the docblock and the statement of an anonymous class, with a blank line', "/** Doc. */\n// note\n\n\$o = new\n    #[A]\n    class {};\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['one docblock, two anonymous classes in one expression: the first owns it', "function choose(bool \$flag): object\n{\n    /** Doc. */\n\n    return \$flag\n        ? new\n            #[A]\n            class {}\n        : new\n            #[B]\n            class {};\n}\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['nested anonymous class in the constructor arguments, blank line after the docblock: one finding, for the inner class', "/** Doc. */\n\n\$o = new\n    #[A]\n    class(\n        new\n            #[B]\n            class {},\n    ) {};\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['nested anonymous class in the constructor arguments, no blank line after the docblock', "/** Doc. */\n\$o = new\n    #[A]\n    class(\n        new\n            #[B]\n            class {},\n    ) {};\n", [], 'any'],
    ['docblock of the outer chain taken by an inner anonymous class: no finding for the outer class', "/** A. */\n\n\$o = new\n    #[A]\n    /** B. */\n    class(new\n        #[B]\n        class {}) {};\n", [], 'any'],
    ['docblock in the constructor arguments of an anonymous class is Unresolved', "/** C. */\n\n\$o = new\n    #[A]\n    class(/** D. */ 1) {};\n", ['ATTRIBUTE_UNSUPPORTED'], 'any'],
    ['trailing line comment after an anonymous class attribute', "\$o = new\n    #[A] // note\n    class {};\n", ['ATTRIBUTE_NOT_OWN_LINE'], true],
    ['declaration indentation undecided (multi-line comment before the keyword)', "\$o = new\n    #[A]\n    /* a\n     */ class {};\n", ['ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED'], true],
    ['comment and declaration sharing a line, not indented', "\$o = new\n    #[A]\n/* note */ class {};\n", ['ANONYMOUS_CLASS_DECLARATION_INDENT'], true],
    ['yield from array, bracket on the yield line', $gen . "    yield from [\n        1,\n        2,\n    ];\n}\n", [], true],
    ['yield from array, bracket on its own line', $gen . "    yield from\n    [\n        1,\n        2,\n    ];\n}\n", ['YIELD_FROM_ARRAY_OPENER_OWN_LINE'], true],
    ['yield from single-line array on a later line (not applicable)', $gen . "    yield from\n        [1, 2];\n}\n", [], true],
    // Section 11, arrays: the opening bracket stays on the line of what it belongs to (the preset misses these operands).
    ['conformant return array', "function f(): array\n{\n    return [\n        1,\n        2,\n    ];\n}\n", [], true],
    ['return array, bracket on its own line', "function f(): array\n{\n    return\n    [\n        1,\n        2,\n    ];\n}\n", ['ARRAY_OPENER_OWN_LINE'], true],
    ['conformant array cast', "\$x = (array) [\n    1,\n    2,\n];\n", [], true],
    ['array cast, bracket on its own line', "\$x = (array)\n[\n    1,\n    2,\n];\n", ['ARRAY_OPENER_OWN_LINE'], true],
    ['unary not, bracket on its own line', "\$x = !\n[\n    1,\n    2,\n];\n", ['ARRAY_OPENER_OWN_LINE'], true],
    ['error suppression, bracket on its own line', "\$x = @\n[\n    1,\n    2,\n];\n", ['ARRAY_OPENER_OWN_LINE'], true],
    ['unpacked argument, bracket on its own line', "foo(\n    ...\n    [\n        1,\n        2,\n    ],\n);\n", ['ARRAY_OPENER_OWN_LINE'], true],
    ['unpacked argument, bracket on the operator line', "foo(\n    ... [\n        1,\n        2,\n    ],\n);\n", [], true],
    ['yield array, bracket on its own line', $gen . "    yield\n    [\n        1,\n        2,\n    ];\n}\n", ['ARRAY_OPENER_OWN_LINE'], true],
    ['array as an argument starts its own line', "foo(\n    [\n        1,\n        2,\n    ],\n);\n", [], true],
    ['first value on the line of the bracket', "\$x = [1,\n    2,\n];\n", ['ARRAY_FIRST_VALUE_SAME_LINE'], true],
    ['two values on one line', "\$x = [\n    1, 2,\n    3,\n];\n", ['ARRAY_MULTIPLE_VALUES_ON_LINE'], true],
    ['closing bracket on the line of the last value', "\$x = [\n    1,\n    2];\n", ['ARRAY_CLOSER_NOT_ON_NEXT_LINE'], true],
    // Section 9: no protected enum member.
    ['conformant enum', "enum E\n{\n    case A;\n\n    private const X = 1;\n}\n", [], true],
    ['enum protected constant', "enum E\n{\n    case A;\n\n    protected const X = 1;\n}\n", ['ENUM_PROTECTED_MEMBER'], true],
    // Section 12: attributes of named structures and parameters.
    ['conformant attributes', "#[A]\n#[B(1)]\nclass C\n{\n    public int \$p = 1;\n}\n", [], true],
    ['attribute with empty parentheses', "#[A()]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_EMPTY_PARENTHESES'], true],
    ['attribute on the line of the class', "#[A] class C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_NOT_OWN_LINE'], true],
    ['blank line after the attribute', "#[A]\n\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_BLANK_LINE'], true],
    ['blank line between attribute blocks of a class', "#[A]\n\n#[B]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_BLANK_LINE'], true],
    ['docblock after the attribute', "#[A]\n/** Doc. */\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], true],
    ['docblock between two attribute blocks', "#[A]\n/** Doc. */\n#[B]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], true],
    ['docblock before two attribute blocks', "/** Doc. */\n#[A]\n#[B]\nclass C\n{\n    public int \$p = 1;\n}\n", [], true],
    ['blank line between docblock and attribute', "/** Doc. */\n\n#[A]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_BLANK_LINE'], true],
    ['compound attributes without a space after the comma', "#[A,B]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_COMMA_SPACING'], true],
    ['compound attributes with a space before the comma', "#[A , B]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_COMMA_SPACING'], true],
    ['compound attribute list split across lines', "#[A,\n    B]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_LIST_SPLIT_IN_BLOCK'], true],
    ['split arguments beside another attribute', "#[A(\n    1,\n    2,\n), B]\nclass C\n{\n    public int \$p = 1;\n}\n", ['ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE', 'ATTRIBUTE_LIST_SPLIT_IN_BLOCK'], true],
    ['closure attribute on its own line as an argument', "foo(\n    #[A]\n    fn(): int => 1,\n);\n", [], true],
    ['closure attribute on its own line in a parenthesized assignment (the form the preset leaves as it is)', "\$f = (\n    #[A]\n    function (): void {\n        return;\n    }\n);\n", [], true],
    ['arrow function attribute on its own line in a parenthesized assignment', "\$f = (\n    #[A]\n    fn() => 1\n);\n", [], true],
    ['closure attribute on its own line in a parenthesized return', "function g(): callable\n{\n    return (\n        #[A]\n        fn() => 1\n    );\n}\n", [], true],
    ['closure attribute inline in an assignment', "\$f = #[A] function (): void {\n    return;\n};\n", ['ATTRIBUTE_NOT_OWN_LINE'], true],
    ['closure attribute inline as an argument', "foo(#[A] fn(): int => 1);\n", ['ATTRIBUTE_NOT_OWN_LINE'], true],
    ['closure attribute followed by a line break before function, in an assignment', "\$f = #[A]\n    function (): void {\n        return;\n    };\n", ['ATTRIBUTE_NOT_OWN_LINE'], true],
    ['closure attribute on its own line after a bare assignment operator (the preset rewrites the operator placement)', "\$f =\n    #[A]\n    function (): void {\n        return;\n    };\n", [], 'any'],
    ['blank line between a closure attribute and the closure', "foo(\n    #[A]\n\n    fn(): int => 1,\n);\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['reference-returning closure, parameter attribute with two spaces', "\$f = function &(#[A]  \$x) {\n    return \$x;\n};\n", ['ATTRIBUTE_PARAMETER_INLINE_SPACING'], 'any'],
    ['reference-returning arrow function, parameter attribute with two spaces', "\$f = fn&(#[A]  \$x) => \$x;\n", ['ATTRIBUTE_PARAMETER_INLINE_SPACING'], 'any'],
    ['blank line between two parameter attribute blocks', "function f(\n    #[A]\n\n    #[B]\n    int \$a,\n): void\n{\n    return;\n}\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['blank line between a parameter attribute and its parameter', "function f(\n    #[A]\n\n    int \$a,\n): void\n{\n    return;\n}\n", ['ATTRIBUTE_BLANK_LINE'], 'any'],
    ['second parameter attribute block indented differently', "function f(\n    #[A]\n        #[B]\n    int \$a,\n): void\n{\n    return;\n}\n", ['ATTRIBUTE_PARAMETER_INDENT'], 'any'],
    ['array after an if block, first value and closing bracket', "if (\$x) {\n    \$y = 1;\n}\n[1,\n    2];\n", ['ARRAY_FIRST_VALUE_SAME_LINE', 'ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 'any'],
    ['index access on an interpolated string is not an array declaration', "\$x = \"\$s\"[\n    0];\n", [], true],
    ['parameter attribute not on its own line in a split list', "function f(#[A]\n    int \$a): void\n{\n    return;\n}\n", ['ATTRIBUTE_PARAMETER_NOT_OWN_LINE'], true],
];
foreach ($paired as [$label, $body, $expectedCodes, $lanesClean]) {
    $source = $header . $body;
    $parsed = SourceTokenizer::parseContents('paired.php', $source);
    $found = $parsed->source === null ? ['PARSE'] : array_map(static fn($d): string => $d->code, SupplementalChecker::check($parsed->source));
    $check($found === $expectedCodes, 'paired input "' . $label . '": the supplemental checker reports ' . ($expectedCodes === [] ? 'nothing' : implode(',', $expectedCodes)));
    if ($lanesClean === 'tool') {
        // The real class_definition rule moves the attribute up to the `new` line when a comment sits between them: an edit
        // outside the approved join, so the strategy B lane reports it and never accepts. The combined result is a rejection
        // by the lane and, independently, by the supplemental checker where it decides.
        [$r, $laneCodes] = $run(FixerLane::ClassDefinition, [new SourceFile('paired.php', $source)]);
        $check($r->outcome() === Outcome::Violation && $laneCodes === ['STRATEGY_B_UNCLASSIFIED_EDIT'], 'paired input "' . $label . '": the class_definition lane rejects the real rewrite as an unclassified edit');
    } elseif ($lanesClean === 'any') {
        // Reported for the record only: what the real lanes do with this shape is not asserted and no acceptance is claimed.
        foreach ([FixerLane::ClassDefinition, FixerLane::MethodArgumentSpace, FixerLane::OtherRules] as $lane) {
            [$r] = $run($lane, [new SourceFile('paired.php', $source)]);
            echo 'INFO paired input "' . $label . '": the ' . $lane->name . ' lane outcome is ' . $r->outcome()->name . "\n";
        }
    } elseif ($lanesClean === true) {
        foreach ([FixerLane::ClassDefinition, FixerLane::MethodArgumentSpace, FixerLane::OtherRules] as $lane) {
            [$r] = $run($lane, [new SourceFile('paired.php', $source)]);
            $check($r->outcome() === Outcome::Accepted, 'paired input "' . $label . '": the ' . $lane->name . ' lane reports nothing (the preset does not verify this obligation)');
        }
    }
}

echo $failures === 0 ? "PASS strategy B real-tool integration\n" : "FAIL strategy B real-tool integration: $failures failing check(s)\n";
exit($failures === 0 ? 0 : 1);
