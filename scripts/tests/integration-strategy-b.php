<?php

declare(strict_types=1);

// Real-tool integration of strategy B (DEC-008). Run by scripts/lane-checks/php-cs-fixer.sh with the isolated tool's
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
$unsafe = [new SourceFile('../escape.php', "<?php\n")];
[$r, $codes] = $run(FixerLane::ClassDefinition, $unsafe);
$check($codes === ['STRATEGY_B_PATH_REFUSED'] && $r->outcome() === Outcome::Error, 'a traversal path is refused before any write');
$check(!file_exists(sys_get_temp_dir() . '/escape.php'), 'no file was written outside the disposable workspace');
shell_exec('rm -rf ' . escapeshellarg($tmp));

echo $failures === 0 ? "PASS strategy B real-tool integration\n" : "FAIL strategy B real-tool integration: $failures failing check(s)\n";
exit($failures === 0 ? 0 : 1);
