<?php

declare(strict_types=1);

// Mutation controls for the switch checker (P4-02): each mutant changes one real decision of the checker in a
// temporary copy of src/ and the unit suite must then FAIL, so that a decision nobody tests cannot silently regress.
// The mutants sit at the boundaries the contract depends on, not at arbitrary lines. A mutant that survives, or a
// replacement that no longer matches exactly once, fails this script (exit 1). The checkout is never modified.
// Usage: php scripts/tests/mutation-switch-checker.php
$root = dirname(__DIR__, 2);

/** @var list<array{string, string, string, string}> $mutants file, search, replace, why it matters */
$mutants = [
    ['src/CaseFlow/TerminationAnalyzer.php', "[T_BREAK, T_CONTINUE, T_RETURN, T_GOTO, T_THROW, T_EXIT]) => [self::simpleEnd(\$tokens, \$first, \$end), Termination::Terminates]", "[T_BREAK, T_CONTINUE, T_RETURN, T_GOTO, T_THROW, T_EXIT]) => [self::simpleEnd(\$tokens, \$first, \$end), Termination::FallsThrough]", 'a jump statement stops terminating a case'],
    ['src/CaseFlow/TerminationAnalyzer.php', "\$results[array_key_last(\$results)] === Termination::Terminates", "in_array(Termination::Terminates, \$results, true)", 'any terminator anywhere counts as the ending'],
    ['src/CaseFlow/TerminationAnalyzer.php', "return [\$index, \$hasElse ? self::allBranches(\$branches) : Termination::FallsThrough];", "return [\$index, self::allBranches(\$branches)];", 'an if without else is read as terminating'],
    ['src/CaseFlow/TerminationAnalyzer.php', "\$token->is([T_WHILE, T_FOR, T_FOREACH, T_DO, T_SWITCH, T_DECLARE]) => [self::compound(\$tokens, \$first, \$end), Termination::Unknown]", "\$token->is([T_WHILE, T_FOR, T_FOREACH, T_DO, T_SWITCH, T_DECLARE]) => [self::compound(\$tokens, \$first, \$end), Termination::Terminates]", 'a nested break in a loop is counted for the outer case'],
    ['src/CaseFlow/SwitchChecker.php', "if (\$candidates > 0) {\n            \$diagnostics[] = self::violation(\$path, \$label->line, 'SWITCH_CLAIM_ON_FINAL_CASE'", "if (false) {\n            \$diagnostics[] = self::violation(\$path, \$label->line, 'SWITCH_CLAIM_ON_FINAL_CASE'", 'a claim on the final case is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::isUncertain(\$judged)) {\n            return self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_NOT_CLEAR'", "if (false) {\n            return self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_NOT_CLEAR'", 'an uncertain claim is read as clear'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::opposes(\$judged)) {\n            return self::unresolved(\$path, \$comment->line, 'SWITCH_CLAIM_OPPOSES'", "if (false) {\n            return self::unresolved(\$path, \$comment->line, 'SWITCH_CLAIM_OPPOSES'", 'a record attests an opposing claim (witness 3)'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::isUncertain(\$judged) || FallThroughWording::opposes(\$judged) || FallThroughWording::declaresBreak(\$judged)) {\n                return \$contradiction;", "if (false) {\n                return \$contradiction;", 'a contradicting neighbor naming the break is accepted (witness 2)'],
    ['src/CaseFlow/SwitchChecker.php', "} elseif (FallThroughWording::negates(\$judged) || (FallThroughWording::isUncertain(\$judged) && FallThroughWording::namesTransfer(\$judged))) {\n            return \$contradiction;", "} elseif (false) {\n            return \$contradiction;", 'an explicit negation about the next case is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "} elseif (!FallThroughWording::namesCaseOrSwitch(\$judged)) {\n            return null;", "} elseif (false) {\n            return null;", 'an unrelated neighbor is no longer ordinary (witness 4)'],
    ['src/CaseFlow/SwitchChecker.php', "if (\$ledger->hasContext(\$path, \$label->line, \$label->text, \$claim, \$text)) {\n                return null;", "if (true) {\n                return null;", 'a context record is no longer required for an ambiguous neighbor'],
    ['src/CaseFlow/SwitchChecker.php', "if (!\$label->isDefault && self::isBareMultilineCondition(\$tokens, \$label)) {", "if (false) {", 'a bare multi-line case condition is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::mentionsFallThrough(FallThroughWording::commentText(\$comment->text))) {\n                \$diagnostics[] = self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_MISPLACED'", "if (false) {\n                \$diagnostics[] = self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_MISPLACED'", 'a misplaced claim is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "if (str_contains(\$comment->text, \"\\n\")) {\n                if (FallThroughWording::mentionsFallThrough(\$text)) {", "if (false) {\n                if (FallThroughWording::mentionsFallThrough(\$text)) {", 'a multi-line block comment claim is no longer unresolved'],
    ['src/CaseFlow/SwitchChecker.php', "if (\$lastCode === null) {\n            return \$diagnostics;\n        }\n\n        \$termination = self::termination(\$path, \$tokens, \$bodyStart", "if (false) {\n            return \$diagnostics;\n        }\n\n        \$termination = self::termination(\$path, \$tokens, \$bodyStart", 'stacked empty labels are treated as undocumented fall-throughs'],
    ['src/CaseFlow/SwitchLocator.php', "} elseif (\$token->text === ':' && \$pending > 0) {\n                \$pending--;", "} elseif (false) {\n                \$pending--;", 'a ternary colon ends the case label'],
    ['src/CaseFlow/SwitchLocator.php', "if (\$token->is(T_SWITCH)) {\n                \$index = self::end(\$tokens, \$index);\n                continue;\n            }\n            if (\$tokens->opensGroup(\$index)) {\n                \$closer = \$tokens->closer(\$index);\n                if (\$closer === null) {\n                    throw new UnsupportedStructure('An unbalanced group inside a switch body.', \$token->line);", "if (false) {\n                \$index = self::end(\$tokens, \$index);\n                continue;\n            }\n            if (\$tokens->opensGroup(\$index)) {\n                \$closer = \$tokens->closer(\$index);\n                if (\$closer === null) {\n                    throw new UnsupportedStructure('An unbalanced group inside a switch body.', \$token->line);", 'a nested alternative-syntax switch leaks its labels into the outer switch'],
    ['src/CaseFlow/SwitchChecker.php', "\$neighbors[] = [\$group[0][0], implode(' ', \$texts)];", "\$neighbors[] = [\$group[0][0], \$texts[0]];", 'a contradiction wrapped across comment lines is judged line by line'],
    ['src/CaseFlow/SwitchChecker.php', " || (FallThroughWording::isUncertain(\$judged) && FallThroughWording::namesTransfer(\$judged))", "", 'a question about entering the next case is read as unrelated'],
    ['src/CaseFlow/FallThroughWording.php', "if (\$normalized === 'no break') {\n            return true;\n        }", "if (str_contains(\$normalized, 'break')) {\n            return true;\n        }", 'any text mentioning break is read as clear'],
    ['src/CaseFlow/FallThroughWording.php', "(?<![a-z])(?:break|breaks|fall(?:s|ing)?[- ]?through|fallthrough)(?![a-z])/u'", "(?<![a-z])(?:breaks|fall(?:s|ing)?[- ]?through|fallthrough)(?![a-z])/u'", '"break" no longer names the claim vocabulary'],
    ['src/CaseFlow/ClaimRecord.php', "return implode(\"\\t\", [\$this->file, (string) \$this->line, \$this->label, \$this->comment, \$this->neighbor ?? \"\\0\"]);", "return implode(\"\\t\", [\$this->file, \$this->label, \$this->comment, \$this->neighbor ?? \"\\0\"]);", 'a record applies to a different line'],
    ['src/CaseFlow/RecordLedger.php', "if (\$problem !== null) {", "if (false) {", 'a malformed record is accepted'],
];

$php = PHP_BINARY;
$run = static function (string $source) use ($php, $root): int {
    $command = sprintf('PER_CS_KIT_SRC=%s %s %s > /dev/null 2>&1', escapeshellarg($source), escapeshellarg($php), escapeshellarg($root . '/tests/run.php'));
    passthru($command, $status);

    return $status;
};

if ($run($root . '/src') !== 0) {
    fwrite(STDERR, "FAIL: the unmutated unit suite does not pass, so mutants cannot be judged\n");
    exit(1);
}

$survivors = 0;
foreach ($mutants as $number => [$file, $search, $replace, $why]) {
    $work = sys_get_temp_dir() . '/per-cs-kit-mutant-' . bin2hex(random_bytes(5));
    mkdir($work);
    exec('cp -R ' . escapeshellarg($root . '/src') . ' ' . escapeshellarg($work . '/src'));
    $path = $work . '/' . $file;
    $original = (string) file_get_contents($path);
    if (substr_count($original, $search) !== 1) {
        fwrite(STDERR, sprintf("FAIL mutant %d: the search text no longer matches exactly once in %s (%s)\n", $number + 1, $file, $why));
        $survivors++;
        exec('rm -rf ' . escapeshellarg($work));
        continue;
    }
    file_put_contents($path, str_replace($search, $replace, $original));
    $status = $run($work . '/src');
    exec('rm -rf ' . escapeshellarg($work));
    if ($status === 0) {
        fwrite(STDERR, sprintf("FAIL mutant %d SURVIVED: %s (%s)\n", $number + 1, $why, $file));
        $survivors++;
        continue;
    }
    printf("KILLED mutant %d: %s\n", $number + 1, $why);
}

printf("mutants: %d, killed: %d, survived or unmatched: %d\n", count($mutants), count($mutants) - $survivors, $survivors);
exit($survivors === 0 ? 0 : 1);
