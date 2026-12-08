<?php

declare(strict_types=1);

// Mutation controls for the switch checker (P4-02), strategy B lanes and supplemental checks (P4-03), the composed command (P4-04): each mutant changes one real decision of the checker in a
// temporary copy of src/ and the unit suite must then FAIL, so that a decision nobody tests cannot silently regress.
// The mutants sit at the boundaries the contract depends on, not at arbitrary lines. A mutant that survives, or a
// replacement that no longer matches exactly once, fails this script (exit 1). The checkout is never modified.
//
// Every run (the baseline and each mutant) is the complete unit suite of a disposable copy of the whole tree (src/, bin/, tests/
// and the suite fixtures), started with a clean environment, so no source or test selection can be inherited from or
// leaked to a real qualification run: the real runner reads no override at all. A mutant counts as killed only when
// the suite finishes with exit status 1, discovers exactly the baseline's tests, skips none, and an ordinary assertion
// failed with no ERROR line beside it (tests/MutationVerdict.php, unit-tested). A mutant that breaks the program
// instead (parse error, type error, crash, truncated run) is INVALID even when an assertion also failed, and fails
// this script, because it proves nothing about the decision it was meant to test.
// The pipe mutants are killable only on PHP 8.5 or newer, where the pipe operator parses; run this on such a host.
// Usage: php scripts/tests/mutation-switch-checker.php
$root = dirname(__DIR__, 2);

if (PHP_VERSION_ID < 80500) {
    fwrite(STDERR, 'mutation controls: UNQUALIFIED on PHP ' . PHP_VERSION . " (the pipe operator does not parse, so the pipe mutants cannot be killed; run them on PHP 8.5 or newer). Not attempted.\n");
    exit(3);
}

/** @var list<array{string, string, string, string}> $mutants file, search, replace, why it matters */
$mutants = [
    ['src/CaseFlow/TerminationAnalyzer.php', "[T_BREAK, T_CONTINUE, T_RETURN, T_GOTO, T_THROW, T_EXIT]) => [self::simpleEnd(\$tokens, \$first, \$end), Termination::Terminates]", "[T_BREAK, T_CONTINUE, T_RETURN, T_GOTO, T_THROW, T_EXIT]) => [self::simpleEnd(\$tokens, \$first, \$end), Termination::FallsThrough]", 'a jump statement stops terminating a case'],
    ['src/CaseFlow/TerminationAnalyzer.php', "            if (\$result === Termination::Terminates || \$result === Termination::Unreachable) {\n                return Termination::Unreachable;", "            if (\$result === Termination::Terminates || \$result === Termination::Unreachable) {\n                return Termination::Terminates;", 'code after a terminator is read as a clean ending'],
    ['src/CaseFlow/TerminationAnalyzer.php', "return [\$index, \$hasElse ? self::allBranches(\$branches) : Termination::FallsThrough];", "return [\$index, self::allBranches(\$branches)];", 'an if without else is read as terminating'],
    ['src/CaseFlow/TerminationAnalyzer.php', "\$token->is([T_WHILE, T_FOR, T_FOREACH, T_DO, T_SWITCH, T_DECLARE]) => [self::compound(\$tokens, \$first, \$end), Termination::Unknown]", "\$token->is([T_WHILE, T_FOR, T_FOREACH, T_DO, T_SWITCH, T_DECLARE]) => [self::compound(\$tokens, \$first, \$end), Termination::Terminates]", 'a nested break in a loop is counted for the outer case'],
    ['src/CaseFlow/SwitchChecker.php', "if (\$candidates > 0) {\n            \$diagnostics[] = self::violation(\$path, \$label->line, 'SWITCH_CLAIM_ON_FINAL_CASE'", "if (false) {\n            \$diagnostics[] = self::violation(\$path, \$label->line, 'SWITCH_CLAIM_ON_FINAL_CASE'", 'a claim on the final case is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::isUncertain(\$judged)) {\n            return self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_NOT_CLEAR'", "if (false) {\n            return self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_NOT_CLEAR'", 'an uncertain claim is read as clear'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::opposes(\$judged)) {\n            return self::unresolved(\$path, \$comment->line, 'SWITCH_CLAIM_OPPOSES'", "if (false) {\n            return self::unresolved(\$path, \$comment->line, 'SWITCH_CLAIM_OPPOSES'", 'a record attests an opposing claim (witness 3)'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::isUncertain(\$judged) || FallThroughWording::opposes(\$judged) || FallThroughWording::declaresBreak(\$judged)) {\n                return \$contradiction;", "if (false) {\n                return \$contradiction;", 'a contradicting neighbor naming the break is accepted (witness 2)'],
    ['src/CaseFlow/SwitchChecker.php', "FallThroughWording::negates(\$judged) || FallThroughWording::avoids(\$judged)", "FallThroughWording::avoids(\$judged)", 'an explicit negation about the next case is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "} elseif (!FallThroughWording::namesCaseOrSwitch(\$judged)) {\n            return null;", "} elseif (false) {\n            return null;", 'an unrelated neighbor is no longer ordinary (witness 4)'],
    ['src/CaseFlow/SwitchChecker.php', "        if (count(\$members) === 1) {\n            foreach (\$claims as [\$claimText, \$claimPosition]) {", "        if (true) {\n            return null;\n        }\n        if (count(\$members) === 1) {\n            foreach (\$claims as [\$claimText, \$claimPosition]) {", 'a context record is no longer required for an ambiguous neighbor'],
    ['src/CaseFlow/SwitchChecker.php', "if (!\$label->isDefault && self::isBareMultilineCondition(\$tokens, \$label)) {", "if (false) {", 'a bare multi-line case condition is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "if (FallThroughWording::mentionsFallThrough(FallThroughWording::commentText(\$comment->text))) {\n                \$diagnostics[] = self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_MISPLACED'", "if (false) {\n                \$diagnostics[] = self::violation(\$path, \$comment->line, 'SWITCH_CLAIM_MISPLACED'", 'a misplaced claim is accepted'],
    ['src/CaseFlow/SwitchChecker.php', "if (str_contains(\$comment->text, \"\\n\")) {\n                if (FallThroughWording::mentionsFallThrough(\$text)) {", "if (false) {\n                if (FallThroughWording::mentionsFallThrough(\$text)) {", 'a multi-line block comment claim is no longer unresolved'],
    ['src/CaseFlow/SwitchChecker.php', "if (\$lastCode === null) {\n            return \$diagnostics;\n        }\n\n        \$termination = self::termination(\$path, \$tokens, \$bodyStart", "if (false) {\n            return \$diagnostics;\n        }\n\n        \$termination = self::termination(\$path, \$tokens, \$bodyStart", 'stacked empty labels are treated as undocumented fall-throughs'],
    ['src/CaseFlow/SwitchLocator.php', "} elseif (TokenList::isChar(\$token, ':') && \$pending > 0) {\n                \$pending--;", "} elseif (false) {\n                \$pending--;", 'a ternary colon ends the case label'],
    ['src/CaseFlow/SwitchLocator.php', "if (\$token->is(T_SWITCH)) {\n                \$index = self::end(\$tokens, \$index);\n                continue;\n            }\n            if (\$tokens->opensGroup(\$index)) {\n                \$closer = \$tokens->closer(\$index);\n                if (\$closer === null) {\n                    throw new UnsupportedStructure('An unbalanced group inside a switch body.', \$token->line);", "if (false) {\n                \$index = self::end(\$tokens, \$index);\n                continue;\n            }\n            if (\$tokens->opensGroup(\$index)) {\n                \$closer = \$tokens->closer(\$index);\n                if (\$closer === null) {\n                    throw new UnsupportedStructure('An unbalanced group inside a switch body.', \$token->line);", 'a nested alternative-syntax switch leaks its labels into the outer switch'],
    ['src/CaseFlow/SwitchChecker.php', "\$neighbors[] = [\$group[0][0], implode(' ', \$texts),", "\$neighbors[] = [\$group[0][0], \$texts[0],", 'a contradiction wrapped across comment lines is judged line by line'],
    ['src/CaseFlow/SwitchChecker.php', " || (FallThroughWording::isUncertain(\$judged) && FallThroughWording::namesTransfer(\$judged))", "", 'a question about entering the next case is read as unrelated'],
    ['src/CaseFlow/FallThroughWording.php', "if (\$normalized === 'no break') {\n            return true;\n        }", "if (str_contains(\$normalized, 'break')) {\n            return true;\n        }", 'any text mentioning break is read as clear'],
    ['src/CaseFlow/FallThroughWording.php', "(?<![a-z])(?:break|breaks|fall(?:s|ing)?[- ]?through|fallthrough)(?![a-z])/u'", "(?<![a-z])(?:breaks|fall(?:s|ing)?[- ]?through|fallthrough)(?![a-z])/u'", '"break" no longer names the claim vocabulary'],
    ['src/CaseFlow/ClaimRecord.php', "return implode(\"\\t\", [\$this->file, (string) \$this->line, \$this->label, \$this->comment, \$this->neighbor ?? \"\\0\"]);", "return implode(\"\\t\", [\$this->file, \$this->label, \$this->comment, \$this->neighbor ?? \"\\0\"]);", 'a record applies to a different line'],
    ['src/CaseFlow/RecordLedger.php', "if (preg_match('/^[1-9][0-9]*\$/', \$fields[1]) !== 1) {", "if (false) {", 'a record with a non-numeric line is accepted'],
    ['src/CaseFlow/SwitchChecker.php', " || FallThroughWording::avoids(\$judged)", "", 'an explicit avoidance of the next case is accepted with a record'],
    ['src/CaseFlow/SwitchChecker.php', "if (count(\$members) === 1) {", "if (count(\$members) >= 1) {", 'a joined group of neighbor comments is attested by one record'],
    ['src/CaseFlow/TokenList.php', "if (\$current !== null && (\$current->id === ord(')') || \$current->id === ord(']') || \$current->id === ord('}'))) {", "if (\$current !== null && (\$current->text === ')' || \$current->text === ']' || \$current->text === '}')) {", 'a brace inside a string segment closes the switch group (F8-03c)'],
    ['src/CaseFlow/TokenList.php', "return \$token !== null && \$token->id === ord(\$character);", "return \$token !== null && \$token->text === \$character;", 'punctuation is matched by text instead of token kind (F8-03c)'],
    ['src/CaseFlow/TerminationAnalyzer.php', "if (\$token->is(T_EXIT) && self::isCallableExit(\$tokens, \$first, \$end)) {", "if (false) {", 'exit(...) is read as a terminator (F8-03a)'],
    ['src/CaseFlow/SwitchChecker.php', "        if (\$termination === Termination::Unreachable) {\n            return array_merge(\$diagnostics, [self::unreachable(\$path, \$label)]);", "        if (false) {\n            return array_merge(\$diagnostics, [self::unreachable(\$path, \$label)]);", 'code after a terminator is excused by a claim (F8-03b)'],
    ['src/CaseFlow/SwitchChecker.php', "        if (\$termination instanceof Diagnostic) {\n            return array_merge(\$diagnostics, [\$termination]);\n        }\n        if (\$termination === Termination::Unreachable) {", "        if (\$claims === [] && \$termination instanceof Diagnostic) {\n            return array_merge(\$diagnostics, [\$termination]);\n        }\n        if (\$termination === Termination::Unreachable) {", 'a claim turns an unanalysed structure into success (F8-03b)'],
    ['src/CaseFlow/RecordLedger.php', "\$this->bound[\$key][\$occurrence] = true;", "\$this->bound[\$key]['x'] = true;", 'one record silently authorizes several occurrences (F8-02)'],
    ['src/CaseFlow/SwitchLocator.php', "return new CaseLabel(\$keyword, \$colon, \$next, \$isDefault, \$text, \$line);", "return new CaseLabel(\$keyword, \$colon, \$next, \$isDefault, (string) preg_replace('/\\s+/', ' ', \$text), \$line);", 'whitespace inside a literal of a label is normalized (F8-02)'],
    ['src/CaseFlow/SwitchChecker.php', "\$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]) && str_contains(\$token->text, \"\\n\")", "\$token->is([T_WHITESPACE]) && str_contains(\$token->text, \"\\n\")", 'a line break inside a comment of a case condition is not seen (F8-03d)'],
    ['src/CaseFlow/SwitchChecker.php', "if (TokenList::isChar(\$tokens->at(\$first), '(') && \$tokens->closer(\$first) === \$last) {", "if (TokenList::isChar(\$tokens->at(\$first), '(')) {", 'a condition that only starts with a group counts as wrapped (F8-03d)'],
    ["src/StrategyB/ParameterAttributeBlankLine.php", "if (\$structure->isKind(\$previous - 1, T_FUNCTION)) {\n            return true;\n        }", "if (false) {\n            return true;\n        }", "a named function's parameter list is no longer recognized"],
    ["src/StrategyB/ParameterAttributeBlankLine.php", "!\$original->isChar(\$edit->index, ',') || ", "", "the deleted line is accepted after a token that is not a comma"],
    ["src/StrategyB/ParameterAttributeBlankLine.php", "if (\$parameterList === null || !\$this->isParameterList(\$original, \$parameterList)) {", "if (\$parameterList === null) {", "a blank line deleted in a call or array is accepted as a parameter edit"],
    ["src/StrategyB/AnonymousClassAttributeJoin.php", "!str_contains(\$edit->before, \"\\n\") || ", "", "a gap without a line break is accepted as a join"],
    ["src/StrategyB/AnonymousClassAttributeJoin.php", " || (\$edit->after !== '' && \$edit->after !== ' ')", "", "a join that leaves other whitespace is accepted"],
    ["src/StrategyB/AnonymousClassAttributeJoin.php", "return \$structure->isKind(\$before, T_NEW) && \$structure->isKind(\$after, T_CLASS);", "return \$structure->isKind(\$after, T_CLASS);", "an attribute not after `new` counts as the anonymous-class chain"],
    ["src/StrategyB/AnonymousClassAttributeJoin.php", "if (\$original->isKind(\$group, T_ATTRIBUTE) && \$this->isAnonymousClassChain(\$original, \$group)) {", "if (\$original->isKind(\$group, T_ATTRIBUTE)) {", "a join in the attribute of a named class is accepted"],
    ["src/StrategyB/StrategyBLane.php", "if (\$expected !== \$actual) {", "if (false) {", "a file added or removed by the tool is accepted"],
    ["src/StrategyB/StrategyBLane.php", "if (\$comparison->status !== ComparisonStatus::Equal) {", "if (false) {", "a change to a token other than whitespace is accounted as whitespace"],
    ["src/StrategyB/StrategyBLane.php", "if (\$lane === FixerLane::OtherRules) {", "if (false) {", "the base component permits a pattern"],
    ["src/StrategyB/StrategyBLane.php", "if (\$rewritten === \$file->contents) {\n                continue;", "if (false) {\n                continue;", "an unchanged file is accounted as a change"],
    ["src/StrategyB/StrategyBLane.php", "if (isset(\$claimed[\$position])) {", "if (true) {", "every edit is attributed to the permitted pattern"],
    ["src/StrategyB/AnonymousClassAttributeJoin.php", "if (\$index < \$close && str_contains(\$rewritten->gap(\$index) ?? \"\\n\", \"\\n\")) {", "if (false) {", "a partial join or a nested edit in a group that stays multi-line is accepted as the whole join"],
    ["src/StrategyB/StrategyBLane.php", "if (\$files === []) {", "if (false) {", "an empty input is accepted"],
    ["src/StrategyB/EditExtractor.php", "if (\$old !== \$new) {", "if (true) {", "unchanged gaps are listed as edits"],
    ["src/Supplemental/AnonymousClassAttributeChecker.php", "if (\$first !== null && \$first->line === \$new->line) {", "if (false) {", "an anonymous-class attribute on the `new` line is accepted"],
    ["src/StrategyB/AnonymousClassAttributeJoin.php", "if (str_contains(\$rewritten->token(\$index)->text ?? \"\\n\", \"\\n\")) {", "if (false) {", "a group with a line break inside a token is accepted as the whole join"],
    ["src/Supplemental/AnonymousClassAttributeChecker.php", "\$ownLine = \$anchor !== null && \$group->line > \$anchor->line;", "\$ownLine = false;", "the indentation of an attribute that shares its line with a comment is not examined"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$question === null) {\n                    return \$tokens->firstCode(\$index + 1, \$pipeIndex);", "if (true) {\n                    return \$tokens->firstCode(\$index + 1, \$pipeIndex);", "a ternary colon starts a new indentation reference"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$pending === 0) {\n                    return \$index;", "if (true) {\n                    return \$index;", "a colon that follows an unpaired ternary question mark is not recognised"],
    ["src/Supplemental/PipeExpressionStart.php", "            T_DOUBLE_ARROW,\n", "", "a double arrow does not begin a new reference"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$token->is([T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML])) {", "if (false) {", "the tag of a PHP region is skipped as trivia instead of beginning the first statement"],
    ["src/Supplemental/PipeExpressionStart.php", "|| TokenList::isChar(\$head, '$')) {\n            return false;", "|| false) {\n            return false;", "a variable-variable brace is read as a statement block"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$token->is(T_MATCH)) {\n                return false;", "if (false) {\n                return false;", "a match body is read as a statement block"],
    ["src/Supplemental/PipeExpressionStart.php", "return !self::followsNew(\$tokens, \$index);", "return true;", "an anonymous class body is read as a statement block"],
    ["src/Supplemental/PipeExpressionStart.php", "return \$after === null ? null : !TokenList::isChar(\$after, '(');", "return true;", "a closure body is read as a statement block"],
    ["src/Supplemental/PipeExpressionStart.php", "T_SWITCH, T_DECLARE, T_CATCH, T_NAMESPACE, T_INTERFACE, T_TRAIT, T_ENUM])) {", "T_SWITCH, T_DECLARE, T_CATCH])) {", "the block of a namespace, interface, trait or enum is not a statement block"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$tokens->opensGroup(\$index) || TokenList::isChar(\$token, ';')) {\n                return null;", "if (false) {\n                return null;", "an owner that cannot be established is guessed instead of undecided"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$head === null) {\n                    return null;\n                }", "if (true) {\n                    return null;\n                }", "an arrow function in the true branch ends the ternary search"],
    ["src/Supplemental/PipeExpressionStart.php", "if (\$owner !== null && \$owner->is(T_FN)) {\n                    return \$before;", "if (false) {\n                    return \$before;", "the head of an arrow function is not recognised"],
    ["src/Supplemental/PipeExpressionStart.php", "\$index = \$question;", "\$index = \$index;", "the walk does not resume at the question mark of the ternary"],
    ["src/Supplemental/PipeExpressionStart.php", "\$index = \$before;\n\n                continue;", "return null;\n\n                continue;", "a parenthesised part of a return type ends the arrow function head search"],
    ["src/Supplemental/PipeExpressionStart.php", "TokenList::isChar(\$token, '?') && !self::isNullableTypeMark(\$tokens, \$index)", "TokenList::isChar(\$token, '?')", "a nullable type mark is counted as the question mark of a ternary"],
    ["src/Supplemental/AnonymousClassAttributeChecker.php", "if (\$actual === null) {", "if (false) {", "a declaration line that begins inside a comment is judged as a proven indent violation"],
    ["src/Supplemental/ArrayLayoutChecker.php", "\$previous !== null && self::bindsOperand(\$previous)", "\$previous !== null", "an array that starts its line after a comma, parenthesis or bracket is reported as moved"],
    ["src/Supplemental/ArrayLayoutChecker.php", "if (\$previous !== null && \$previous->is(T_AS)) {\n            return true;", "if (\$previous !== null && \$previous->is(T_AS)) {\n            return false;", "a destructuring pattern after as is examined as an array declaration"],
    ["src/Supplemental/ArrayLayoutChecker.php", "if (\$after !== null && TokenList::isChar(\$tokens->at(\$after), '=')) {\n            return true;", "if (\$after !== null && TokenList::isChar(\$tokens->at(\$after), '=')) {\n            return false;", "a destructuring target of an assignment is examined as an array declaration"],
    ["src/Supplemental/ArrayLayoutChecker.php", "if (\$first !== null && \$first->line === \$open->line) {", "if (false) {", "a first value on the line of the opening bracket is accepted"],
    ["src/Supplemental/ArrayLayoutChecker.php", "if (\$start !== null && \$start->line <= \$end) {", "if (\$start !== null && \$start->line < \$end) {", "two values on one line are accepted"],
    ["src/Supplemental/ArrayLayoutChecker.php", "if (\$closer->line <= \$lastEnd) {", "if (\$closer->line < \$lastEnd) {", "a closing bracket on the line of the last value is accepted"],
    ["src/Supplemental/EnumVisibilityChecker.php", "if (\$token->is(T_PROTECTED)) {", "if (false) {", "a protected enum member is accepted"],
    ["src/Supplemental/EnumVisibilityChecker.php", "                    \$member = \$end;", "                    \$member = \$member;", "a protected member of a nested class is read as a member of the enum"],
    ["src/Supplemental/AttributeChecker.php", "\$tokens->firstCode(\$parenOpen + 1, \$end) === null", "true", "an attribute with arguments is reported as having empty parentheses"],
    ["src/Supplemental/AttributeChecker.php", "(!\$spaced && !\$lineBreak)", "false", "attributes of one block without a space after the comma are accepted"],
    ["src/Supplemental/AttributeChecker.php", "if (count(array_unique(\$startLines)) > 1) {", "if (false) {", "an attribute list split across lines in one block is accepted"],
    ["src/Supplemental/AttributeChecker.php", "if ((\$tokens->at(\$start)->line ?? 0) !== self::endLine(\$tokens->at(\$end))) {", "if (false) {", "an attribute with split arguments beside another attribute is accepted"],
    ["src/Supplemental/AttributeChecker.php", "if (\$shares === 'comment' || (\$shares === 'code' && \$kind === 'structure')) {", "if (\$shares === 'comment') {", "a structure attribute that shares its line with code is accepted"],
    ["src/Supplemental/AttributeChecker.php", "                if (\$tokens->at(\$index)?->is(T_DOC_COMMENT) === true && (", "                if (false && (", "a docblock between the attributes and the structure is accepted"],
    ["src/Supplemental/AttributeChecker.php", "if (\$docblock !== null && self::blankBetween(\$tokens, \$docblock + 1, \$firstOpen)) {", "if (false) {", "a blank line between a docblock and its attributes is accepted"],
    ["src/Supplemental/AttributeChecker.php", "if (self::blankBetween(\$tokens, \$lastClose + 1, \$limit)) {", "if (false) {", "a blank line between the attributes and the structure is accepted"],
    ["src/Supplemental/AttributeChecker.php", "            if (\$single) {\n                if (\$after === null", "            if (false) {\n                if (\$after === null", "the single-line parameter list rule is not applied"],
    ["src/Supplemental/AttributeChecker.php", "} elseif (\$indent !== \$parameterIndent && \$parameter->line > (\$tokens->at(\$close)->line ?? 0)) {", "} elseif (false) {", "a parameter attribute indented differently from its parameter is accepted"],
    ["src/Supplemental/AttributeChecker.php", "            return 'anonymous';", "            return 'structure';", "the attributes of an anonymous class are judged as a structure and reported twice"],
    ["src/Supplemental/YieldFromChecker.php", "if (\$closer->line <= \$opener->line) {", "if (true) {", "a multi-line yield from array opening on a later line is accepted"],
    ["src/Supplemental/YieldFromChecker.php", "!str_contains(\$before->text, \"\\n\")", "false", "yield from placement is never examined"],
    ["src/Supplemental/PipeChecker.php", "if (\$before === null || !\$before->is(T_WHITESPACE) || \$after === null || !\$after->is(T_WHITESPACE)) {", "if (false) {", "a pipe without surrounding whitespace is accepted"],
    ["src/Supplemental/PipeChecker.php", "if (self::hasNewline(\$tokens, \$index + 1, \$rightOperand)) {", "if (false) {", "a pipe that ends its line is accepted"],
    ["src/Supplemental/PipeChecker.php", "if (self::hasNewline(\$tokens, \$leftOperand + 1, \$index) && !\$beginsLine) {", "if (false) {", "a line break inside a comment before a pipe is accepted"],
    ["src/Supplemental/PipeChecker.php", "if (\$actual === \$base . self::INDENT_UNIT) {", "if (true) {", "an over-indented continuation pipe is accepted"],
    ["src/Supplemental/SupplementalChecker.php", "...PipeChecker::check(\$source),\n", "", "the pipe checks are not run"],
    ["src/Supplemental/AttributeChecker.php", "if (self::beginsClosure(\$tokens, \$next)) {", "if (false) {", "the attribute of a closure that begins an argument is not examined"],
    ["src/Supplemental/AttributeChecker.php", "return \$token->is([T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG]) || TokenList::isChar(\$token, '&');", "return TokenList::isChar(\$token, '&');", "the engine's own return-by-reference token is not recognised before a parameter list"],
    ["src/Supplemental/AttributeChecker.php", "if (self::blankBetween(\$tokens, \$lastClose + 1, \$next)) {", "if (false) {", "a blank line between the attributes of a parameter and the parameter is accepted"],
    ["src/Supplemental/AttributeChecker.php", "            if (self::blankBetween(\$tokens, \$blocks[\$position - 1][1] + 1, \$blocks[\$position][0])) {\n                \$diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', \$source, \$tokens->at(\$blocks[\$position][0])->line ?? 0, 'There must be no blank line between two attribute blocks of a parameter", "            if (false) {\n                \$diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', \$source, \$tokens->at(\$blocks[\$position][0])->line ?? 0, 'There must be no blank line between two attribute blocks of a parameter", "a blank line between two attribute blocks of a parameter is accepted"],
    ["src/Supplemental/AttributeChecker.php", "            \$gaps[] = [\$blocks[\$position - 1][1] + 1, \$blocks[\$position][0]];", "            \$gaps[] = [0, 0];", "a docblock between two attribute blocks is not judged"],
    ["src/Supplemental/AttributeChecker.php", "        \$diagnostics = self::docblocksAfterTheFirstBlock(\$source, \$tokens, \$blocks, \$class, \$run);", "        \$diagnostics = [];", "the order of a docblock in the attributes of an anonymous class is not judged"],
    ["src/Supplemental/AttributeChecker.php", "        } elseif (\$owner < \$new && self::blankBetween(\$tokens, \$owner + 1, \$firstOpen)) {", "        } elseif (false) {", "the blank line between the docblock of an anonymous class and its attributes is not judged"],
    ["src/Supplemental/AttributeChecker.php", "} elseif (\$token->is([T_FN, T_FUNCTION]) || TokenList::isChar(\$token, '}')) {", "} elseif (\$token->is([T_FN, T_FUNCTION])) {", "a closed brace group no longer takes the pending docblock"],
    ["src/Supplemental/AttributeChecker.php", "} elseif (\$token->is([T_FN, T_FUNCTION]) ||", "} elseif (", "a closure or an arrow function no longer takes the pending docblock"],
    ["src/Supplemental/AttributeChecker.php", "            } elseif (\$depth === 0 && TokenList::isChar(\$token, '{')) {", "            } elseif (TokenList::isChar(\$token, '{')) {", "a brace inside the constructor arguments is read as the class body"],
    ["src/Supplemental/AttributeChecker.php", "        if (\$owner > \$class) {", "        if (false) {", "a docblock in the constructor arguments is no longer Unresolved"],
    ["src/Supplemental/AttributeChecker.php", "(\$only === null || in_array(\$index, \$only, true))", "true", "a docblock that another class takes is judged as an order violation of this one"],
    ["src/Supplemental/AttributeChecker.php", "        if (\$owner === null || \$token === null || str_contains(\$token->text, '@var')) {", "        if (\$owner === null || \$token === null) {", "an inline variable annotation as the owner is judged"],
    ["src/Supplemental/AttributeChecker.php", " || TokenList::isChar(\$token, '{')) {\n                \$start = \$index + 1;", ") {\n                \$start = \$index + 1;", "an opening brace no longer ends the walk back to the start of the statement"],
    ["src/Supplemental/AttributeChecker.php", "            if (\$token === null || self::sharesLine(\$tokens, \$open, \$close) !== null) {\n                continue;", "            if (\$token === null || self::sharesLine(\$tokens, \$open, \$close) === null) {\n                continue;", "the indentation of every block of a parameter is not judged"],
    ["src/Supplemental/ArrayLayoutChecker.php", "return \$ends === null ? null : !\$ends;", "return \$ends === null ? null : \$ends;", "a bracket after a statement block is read as an index access (and the reverse)"],
    ["src/Supplemental/ArrayLayoutChecker.php", " || TokenList::isChar(\$token, '\"')", "", "a bracket after the closing quote of an interpolated string is examined as an array declaration"],
    ["src/Supplemental/ArrayLayoutChecker.php", "if (\$operand === null) {", "if (false) {", "a brace whose owner is not established is decided as an array declaration"],
    ["src/Supplemental/PipeExpressionStart.php", "return \$open === null ? null : self::endsExpression(\$tokens, \$close, \$open);", "return false;", "a closing group is never read as the end of a statement"],
    ["src/Supplemental/SupplementalChecker.php", "...AnonymousClassAttributeChecker::check(\$source),\n", "", "the anonymous-class attribute check is not run"],
    ["src/Supplemental/SupplementalChecker.php", "...YieldFromChecker::check(\$source),\n", "", "the yield from check is not run"],
    ["src/Supplemental/SupplementalChecker.php", "...ArrayLayoutChecker::check(\$source),\n", "", "the array layout check is not run"],
    ["src/Supplemental/SupplementalChecker.php", "...EnumVisibilityChecker::check(\$source),\n", "", "the enum visibility check is not run"],
    ["src/Supplemental/SupplementalChecker.php", "...AttributeChecker::check(\$source),\n", "", "the attribute check is not run"],
    ["src/Cli/ComposedVerification.php", "if (\$syntax->completed) {", "if (true) {", "a validation that could not judge is counted as executed"],
    ["src/Cli/ComposedVerification.php", "if (\$classDefinition->completed) {", "if (true) {", "a class_definition lane that did not run is counted as executed"],
    ["src/Cli/ComposedVerification.php", "if (\$basePreset->completed) {", "if (true) {", "a base-preset lane that did not run is counted as executed"],
    ["src/Cli/ComposedVerification.php", "if (\$this->allCompleted([\$classDefinition, \$methodArguments, \$basePreset])) {", "if (true) {", "the token comparison is counted as executed although a lane did not run"],
    ["src/Cli/ComposedVerification.php", "if (\$unparsable) {", "if (false) {", "the passes that need tokens run on a tree with an unparsable source"],
    ["src/Cli/ComposedVerification.php", "\$one === \$two || ", "", "a repeated root is not refused"],
    ["src/Cli/ComposedVerification.php", "\$one === '' || ", "", "the current directory as the first root does not overlap the others"],
    ["src/Cli/ComposedVerification.php", "\$two === '' || ", "", "the current directory as a later root does not overlap the others"],
    ["src/Cli/ComposedVerification.php", "str_starts_with(\$two, \$one . '/')", "false", "a root inside an earlier root is not refused"],
    ["src/Cli/ComposedVerification.php", "str_starts_with(\$one, \$two . '/')", "false", "a root that contains a later root is not refused"],
    ["src/Cli/ComposedVerification.php", "strtolower(pathinfo(\$path, PATHINFO_EXTENSION))", "pathinfo(\$path, PATHINFO_EXTENSION)", "an upper-case PHP-associated suffix is dropped silently"],
    ["src/Cli/ComposedVerification.php", "!in_array(\$diagnostic->code, ['PHP_SUFFIX_NOT_SELECTED', 'PHP_SOURCE_NOT_SELECTED'], true) && ", "", "a PHP-associated suffix stops the run instead of being reported beside it"],
    ["src/Cli/ComposedVerification.php", "'PHP_SOURCE_NOT_SELECTED'], true) && !str_starts_with(\$diagnostic->code, 'RECORD_')", "'PHP_SOURCE_NOT_SELECTED'], true)", "a finding about the review records stops the run"],
    ["src/Cli/ComposedVerification.php", "if (\$files === [] && \$diagnostics === []) {", "if (false) {", "no root at all is not reported as an empty inventory"],
    ["src/Cli/PhpSyntaxValidator.php", "if (\$status === 0 && str_contains(\$output, self::OK)) {", "if (str_contains(\$output, self::OK)) {", "the words of success are accepted with a failing exit status"],
    ["src/Cli/PhpSyntaxValidator.php", "if (\$status === 0 && str_contains(\$output, self::OK)) {", "if (\$status === 0) {", "a zero exit status is accepted without PHP's own words"],
    ["src/Cli/PhpSyntaxValidator.php", "if (\$status === 255 && preg_match(", "if (preg_match(", "a rejection is read from output with any exit status"],
    ["src/Cli/Application.php", "return \$arguments === [] ? 2 : 0;", "return 0;", "a missing command exits successfully"],
    ["src/Cli/Application.php", "if (str_starts_with(\$root, '/') || preg_match(", "if (preg_match(", "an absolute root is accepted"],
    ["src/StrategyB/StrategyBLane.php", "return new LaneResult(\$lane, [\$run->failure], count(\$files), 0, 0, false);", "return new LaneResult(\$lane, [\$run->failure], count(\$files), 0, 0);", "a lane whose tool failed is reported as completed"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "str_contains(\$edit->before, \"\\n\") || ", "", "a brace edit that starts from a line break is claimed"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "|| \$original->closerOf(\$brace) !== \$brace + 1", "", "a brace edit before a non-empty body is claimed"],
    ["src/Source/SourceInventory.php", "if (self::isUnselectedPhp(\$name, \$contents)) {", "if (false) {", "an identifiable PHP file outside the selected names is not listed for the caller"],
    ["src/Source/SourceInventory.php", "(?:env[ \\t]+(?:-\\S+[ \\t]+)*)?php", "php", "a PHP interpreter named through env is not recognised"],
    ["src/Source/SourceInventory.php", "php[0-9.]*(?:[ \\t]", "php(?:[ \\t]", "a versioned PHP interpreter is not recognised"],
    ["src/Source/SourceInventory.php", "(?:[ \\t][^\\r\\n]*)?(?:\\r?\\n|\\z)/'", "(?:[ \\t][^\\r\\n]*)?/'", "a different interpreter whose name starts with php is taken for PHP"],
    ["src/Source/SourceInventory.php", "(?:[ \\t][^\\r\\n]*)?(?:\\r?\\n|\\z)/'", "(?:\\r?\\n|\\z)/'", "a PHP interpreter with options is not recognised"],
    ["src/Source/SourceInventory.php", "(?:\\xEF\\xBB\\xBF)?[ \\t\\r\\n]*<", "[ \\t\\r\\n]*<", "an opening tag after a byte order mark is not recognised"],
    ["src/Source/SourceInventory.php", "(?:\\xEF\\xBB\\xBF)?[ \\t\\r\\n]*<", "(?:\\xEF\\xBB\\xBF)?<", "an opening tag after leading whitespace is not recognised"],
    ["src/Source/SourceInventory.php", "(?:php(?=\\s|\\z)|=)/i'", "(?:php|=)/i'", "an opening-tag lookalike such as <?phpx is taken for PHP"],
    ["src/Source/SourceInventory.php", "(?:php(?=\\s|\\z)|=)/i'", "php(?=\\s|\\z)/i'", "the short echo tag is not recognised"],
    ["src/Source/SourceInventory.php", "(?:php(?=\\s|\\z)|=)/i'", "(?:php(?=\\s|\\z)|=)/'", "an upper-case opening tag is not recognised"],
    ["src/Cli/ComposedVerification.php", "} elseif (isset(\$unselected[\$path])) {", "} elseif (false) {", "an identifiable PHP file outside the selected names is not reported"],
    ["src/Cli/ComposedVerification.php", "\$unselected[self::join(\$prefix, \$path)] = true;", "\$unselected[\$path] = true;", "the root prefix is lost when the unselected PHP is matched to the reported path"],
    ["src/Cli/ComposedVerification.php", "['PHP_SUFFIX_NOT_SELECTED', 'PHP_SOURCE_NOT_SELECTED'], true)", "['PHP_SUFFIX_NOT_SELECTED'], true)", "an unselected PHP file stops the run instead of being reported beside the checks"],
    ["src/Source/SourceInventory.php", "if (!in_array(strtolower(pathinfo(\$name, PATHINFO_EXTENSION)), self::MARKUP_SUFFIXES, true)) {", "if (false) {", "a PHP example in prose or data is taken for maintained mixed source"],
    ["src/Source/SourceInventory.php", "strtolower(pathinfo(\$name, PATHINFO_EXTENSION)), self::MARKUP_SUFFIXES", "pathinfo(\$name, PATHINFO_EXTENSION), self::MARKUP_SUFFIXES", "an upper-case markup suffix is not recognised"],
    ["src/Source/SourceInventory.php", "[T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO])) {\n                return true;", "[T_OPEN_TAG_WITH_ECHO])) {\n                return true;", "a markup template with a long PHP opening tag is not recognised"],
    ["src/Source/SourceInventory.php", "[T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO])) {\n                return true;", "[T_OPEN_TAG])) {\n                return true;", "a markup template with only echo tags is not recognised"],
    ["src/Source/SourceInventory.php", "['html', 'htm', 'xhtml']", "['htm', 'xhtml']", "an html template is not recognised"],
    ["src/Source/SourceInventory.php", "['html', 'htm', 'xhtml']", "['html', 'xhtml']", "an htm template is not recognised"],
    ["src/Source/SourceInventory.php", "['html', 'htm', 'xhtml']", "['html', 'htm']", "an xhtml template is not recognised"],
    ["src/Source/SourceInventory.php", "return self::identifiesPhp(\$contents) || self::identifiesMixedPhp(\$name, \$contents);", "return self::identifiesMixedPhp(\$name, \$contents);", "a script that starts as PHP is no longer identified beside the templates"],
    ["src/StrategyB/StrategyBLane.php", "\$completed = \$completed && \$finding->outcome !== Outcome::Error;", "\$completed = \$completed && true;", "an unparsable rewrite leaves its lane counted as complete"],
    ["src/StrategyB/StrategyBLane.php", "        \$completed = true;\n        foreach (\$files as \$file) {", "        \$completed = false;\n        foreach (\$files as \$file) {", "a lane over files the tool did not change is never complete"],
    ["src/Cli/ComposedVerification.php", "new VerificationReport([...\$recordDiagnostics, \$overlap], [])", "new VerificationReport([...\$recordDiagnostics, \$overlap], [RequiredChecks::SOURCE_INVENTORY])", "overlapping roots count the inventory as executed before any traversal"],
    ["src/Cli/ComposedVerification.php", "\$this->traversalCompleted(\$diagnostics, \$recordDiagnostics) ? [RequiredChecks::SOURCE_INVENTORY] : []", "[RequiredChecks::SOURCE_INVENTORY]", "a refused entry still counts the inventory as executed"],
    ["src/Cli/ComposedVerification.php", "if (\$diagnostic->outcome === Outcome::Error) {\n                return false;", "if (\$diagnostic->outcome !== Outcome::Error) {\n                return false;", "an empty traversal is taken for an incomplete one"],
    ["src/Cli/ComposedVerification.php", "array_slice(\$diagnostics, count(\$recordDiagnostics))", "\$diagnostics", "a finding about the review records is read as a refused traversal"],
    ["src/Cli/ComposedVerification.php", "new CheckRun(new VerificationReport(\$diagnostics, \$executed), 0, count(\$ignored), count(\$files))", "new CheckRun(new VerificationReport(\$diagnostics, \$executed), count(\$files), count(\$ignored), count(\$files))", "files captured by a run that stopped are counted as examined"],
    ["src/Cli/Application.php", "            \$run->captured,\n", "            \$run->examined,\n", "the captured count prints the examined count"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "if (\$original->isKind(\$after, [T_COMMENT, T_DOC_COMMENT])) {", "if (\$original->isKind(\$after, [T_DOC_COMMENT])) {", "a line or block comment between the keyword and the name hides a named declaration"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "if (\$original->isKind(\$after, [T_COMMENT, T_DOC_COMMENT])) {", "if (\$original->isKind(\$after, [T_COMMENT])) {", "a documentation comment between the keyword and the name hides a named declaration"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "return \$original->isKind(\$after, T_STRING);", "return true;", "a keyword without a name token after it is identified as a named declaration"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "return \$original->isKind(\$after, T_STRING);", "return !\$original->isChar(\$after, '{');", "an anonymous class that extends or implements is identified as a named declaration"],
    ["src/StrategyB/EmptyClassBodyBrace.php", "for (\$after = \$keyword + 1;", "for (\$after = \$keyword;", "the name is looked for on the keyword itself"],
    ["src/Cli/ComposedVerification.php", "if (SourceInventory::refusesRoot(\$root)) {", "if (false) {", "a root the inventory refuses is normalised and traversed instead"],
    ["src/Source/SourceInventory.php", "return self::normalizeRoot(\$root) === null;", "return false;", "the root policy never refuses a root in the form given"],
    ["src/Cli/ComposedVerification.php", "Outcome::Error, 'ROOT_PATH_REFUSED'", "Outcome::Unresolved, 'ROOT_PATH_REFUSED'", "a refused root is only unresolved"],
    ["src/Report/OneLine.php", "return sprintf('\\u{%X}', ord(\$unit[1]));", "return \$unit;", "a C1 control is returned as it is"],
    ["src/Report/OneLine.php", "return '\\u{2028}';", "return \$unit;", "the line separator U+2028 is returned as it is"],
    ["src/Report/OneLine.php", "return '\\u{2029}';", "return \$unit;", "the paragraph separator U+2029 is returned as it is"],
    ["src/Report/OneLine.php", "')|./s'", "')/s'", "a byte that is not valid UTF-8 is not matched"],
    ["src/Report/OneLine.php", "if (preg_match('/\\A(?:' . self::UTF8_UNIT . ')\\z/s', \$unit) === 1) {", "if (true) {", "every matched unit is kept, invalid bytes included"],
    ["src/Report/OneLine.php", "return sprintf('\\x%02X', ord(\$unit[0]));", "return \$unit;", "an invalid byte or a control character is returned as it is"],
    ["src/Report/OneLine.php", "\\xED[\\x80-\\x9F][\\x80-\\xBF]", "\\xED[\\x80-\\xBF][\\x80-\\xBF]", "a UTF-16 surrogate is accepted as valid UTF-8"],
    ["src/Report/OneLine.php", "'[\\x20-\\x7E]|[\\xC2-\\xDF]", "'[\\x20-\\x7F]|[\\xC2-\\xDF]", "DEL is accepted as a printable character"],
    ["src/Report/VerificationReport.php", "OneLine::escape(\$diagnostic->path)", "\$diagnostic->path", "a path is printed raw"],
    ["src/Report/VerificationReport.php", "OneLine::escape(\$diagnostic->message)", "\$diagnostic->message", "a message is printed raw"],
    ["src/Cli/Application.php", "array_map(OneLine::escape(...), \$roots)", "\$roots", "the roots of the summary are printed raw"],
    ["src/Cli/Application.php", "'per-cs-kit: ' . OneLine::escape(\$message)", "'per-cs-kit: ' . \$message", "a usage message is printed raw"],
    ["src/Cli/Application.php", "PHP_BINARY, \$err)", "PHP_BINARY)", "the native application sends the tool detail nowhere"],
    ["src/StrategyB/ProcessFixerRunner.php", "str_replace(\$path, '<workspace>', \$detail)", "str_replace(\$path, '', \$detail)", "the workspace path is dropped instead of named"],
    ["src/StrategyB/ProcessFixerRunner.php", "strlen(\$detail) > 400", "strlen(\$detail) > 4000", "the note of a failure is not bounded"],
    ["src/StrategyB/ProcessFixerRunner.php", "\$cut = 400;", "\$cut = 399;", "the note is cut at another length"],
    ["src/StrategyB/ProcessFixerRunner.php", "(ord(\$detail[\$cut]) & 0xC0) === 0x80", "false", "the cut can fall inside a UTF-8 character"],
    ["src/StrategyB/ProcessFixerRunner.php", "': ' . OneLine::escape(\$detail)", "': ' . \$detail", "the note is printed raw"],
    ["src/Report/OneLine.php", "(?=x[0-9A-F]{2}|u\\{", "(?=y[0-9A-F]{2}|u\\{", "a literal introducer of a byte escape is left as it is, so it collides with the real escape"],
    ["src/Report/OneLine.php", "u\\{[0-9A-F]+\\}))|(?:'", "u\\{[0-9A-F]+z\\}))|(?:'", "a literal introducer of a code point escape is left as it is"],
    ["src/Report/OneLine.php", "return '\\x5C';", "return '\\\\';", "the escaped introducer is written as the plain backslash"],
    ["src/Source/SourceInventory.php", "self::refusal('ENTRY_NAME_REFUSED', \$path,", "self::refusal('ENTRY_NAME_REFUSED', str_replace(\"\\n\", '\\x0A', \$path),", "a control name is pre-escaped and then escaped again by the report"],
    ["src/StrategyB/ProcessFixerRunner.php", "SourceInventory::quietly(static fn(): string|false => file_get_contents(\$entry->getPathname()))", "file_get_contents(\$entry->getPathname())", "a rewritten file that cannot be read prints PHP's warning"],
    ["src/StrategyB/ProcessFixerRunner.php", "if (\$output === false) {", "if (false) {", "an unreadable tool output is read as an empty success"],
    ["src/Cli/Application.php", "SourceInventory::quietly(static fn(): string|false => file_get_contents(\$records))", "file_get_contents(\$records)", "an unreadable records file prints PHP's warning"],
    ["src/Cli/ComposedVerification.php", "if (SourceInventory::refusesRoot(\$path)) {", "if (false) {", "a declaration refused as given is read as a path"],
    ["src/Cli/ComposedVerification.php", "if (\$name !== '' && isset(\$selected[\$name])) {", "if (false) {", "a declared selected .php file is read as an unmatched declaration"],
    ["src/Cli/ComposedVerification.php", "if (\$name !== '' && isset(\$unselected[\$name])) {", "if (false) {", "a declared unselected file is not reported as not examined"],
    ["src/Cli/ComposedVerification.php", "} elseif (\$name === '' || !isset(\$refused[\$name])) {", "} else {", "an entry the inventory refused is reported a second time"],
    ["src/Cli/ComposedVerification.php", "elseif (isset(\$declaredScope[\$path])) {", "elseif (false) {", "a declared file that no heuristic identifies is dropped silently"],
    ["src/Cli/ComposedVerification.php", "\$names[] = self::normalize(\$path);", "\$names[] = \$path;", "an equivalent spelling of a declaration is another declaration"],
    ["src/Cli/ComposedVerification.php", "Outcome::Error, 'PHP_SOURCE_DECLARATION_UNMATCHED'", "Outcome::Unresolved, 'PHP_SOURCE_DECLARATION_UNMATCHED'", "an unmatched declaration stops being an error"],
    ["src/Cli/Application.php", "\$declared[] = substr(\$argument, 13);", "\$declared[] = substr(\$argument, 12);", "the option value is cut at the wrong place"],
    ["src/Cli/Application.php", "->run(\$roots, \$ledger, \$recordDiagnostics, \$declared);", "->run(\$roots, \$ledger, \$recordDiagnostics);", "the declarations never reach the verification"],
    ["src/Cli/Application.php", "str_starts_with(\$path, '/') ||", "false ||", "an absolute declaration is accepted"],
    ["src/Cli/ComposedVerification.php", "\$names = array_values(array_unique(\$names, SORT_STRING));", "\$names = array_values(array_unique(\$names, SORT_NUMERIC));", "two different spellings of a numeric name are one identity"],
    ["src/Cli/ComposedVerification.php", "\$diagnostic->outcome === Outcome::Error && \$diagnostic->path !== ''", "\$diagnostic->path !== ''", "a summary Unresolved finding of an empty root counts as a refusal of the declared entry"],
    ["src/Cli/ComposedVerification.php", "\$diagnostic->path !== '' && !str_starts_with(\$diagnostic->code, 'RECORD_')", "\$diagnostic->path !== '' && true", "a finding about the review records counts as a refusal of the declared entry"],
    ["src/Cli/ComposedVerification.php", "new VerificationReport([...\$recordDiagnostics, ...\$refused], [])", "new VerificationReport(\$refused, [])", "a refusal drops the findings about the records that were made before it"],
    ["src/Cli/ComposedVerification.php", "\$name === '' ? '.' : \$name", "\$name", "an unmatched declared `.` is reported with the empty path of a run-level finding"],
    ["src/Cli/ComposedVerification.php", ": '\"' . \$value . '\"';", ": json_encode(\$value, JSON_INVALID_UTF8_SUBSTITUTE);", "two different invalid bytes of a refused argument read the same"],
    ["src/Report/VerificationReport.php", "(\$diagnostic->path === '-' ? '\\x2D' : OneLine::escape(\$diagnostic->path))", "OneLine::escape(\$diagnostic->path)", "a real path spelled `-` reads like the run-level location"],
    ["src/Cli/PhpSyntaxValidator.php", "'-d', 'short_open_tag=' . (filter_var(ini_get('short_open_tag'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0'), ", "", "the lint reads a short tag under another setting than the parser"],
    ["src/StrategyB/ProcessFixerRunner.php", "'-d', 'short_open_tag=' . (filter_var(ini_get('short_open_tag'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0'), ", "", "the base tool reads a short tag under another setting than the parser"],
];

require $root . '/tests/bootstrap.php';

use Maatify\PerCsKit\Tests\MutationVerdict;

$php = PHP_BINARY;
$copy = static function (string $work) use ($root): void {
    foreach (['src', 'bin', 'tests', 'docs/evidence/phase-3/suite'] as $path) {
        if (!is_dir($root . '/' . $path)) {
            fwrite(STDERR, "FAIL: missing $path\n");
            exit(1);
        }
        $parent = dirname($work . '/' . $path);
        if (!is_dir($parent) && !mkdir($parent, 0o777, true)) {
            fwrite(STDERR, "FAIL: cannot create $parent\n");
            exit(1);
        }
        exec('cp -R ' . escapeshellarg($root . '/' . $path) . ' ' . escapeshellarg($work . '/' . $path), $ignored, $copyStatus);
        if ($copyStatus !== 0 || !file_exists($work . '/' . $path)) {
            fwrite(STDERR, "FAIL: cannot copy $path into the disposable tree\n");
            exit(1);
        }
    }
};

/**
 * Runs the full suite of a disposable tree with a clean environment.
 *
 * @return array{int, string} Exit status and the complete output.
 */
$run = static function (string $work) use ($php): array {
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $environment = ['PATH' => (string) getenv('PATH'), 'PER_CS_KIT_REQUIRE_NO_SKIPS' => '1'];
    $process = proc_open([$php, $work . '/tests/run.php'], $descriptors, $pipes, $work, $environment);
    if (!is_resource($process)) {
        return [255, 'cannot start php'];
    }
    $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output];
};

/**
 * Reads the summary of a suite run, or null when the run did not finish.
 *
 * @return array{int, int, int}|null Passed, failed and skipped counts.
 */
$summary = static function (string $output): ?array {
    return preg_match('/^tests: (\d+) passed, (\d+) failed, (\d+) skipped$/m', $output, $match) === 1 ? [(int) $match[1], (int) $match[2], (int) $match[3]] : null;
};

$baselineDirectory = sys_get_temp_dir() . '/per-cs-kit-mutant-' . bin2hex(random_bytes(5));
if (!mkdir($baselineDirectory)) {
    fwrite(STDERR, "FAIL: cannot create the disposable directory\n");
    exit(1);
}
$copy($baselineDirectory);
[$status, $output] = $run($baselineDirectory);
exec('rm -rf ' . escapeshellarg($baselineDirectory));
$baseline = $summary($output);
if ($status !== 0 || $baseline === null || $baseline[0] === 0 || $baseline[1] !== 0 || $baseline[2] !== 0) {
    fwrite(STDERR, "FAIL: the unmutated full suite does not pass with zero failures and zero skips, so mutants cannot be judged\n");
    exit(1);
}
$expected = $baseline[0];

// The mutants are independent (each has its own disposable copy), so a small fixed number of them run at the same time; the
// verdict of each is the same as when they run one after the other, and a run counts as a failure exactly as before.
const MUTATION_PARALLELISM = 3;

$bad = 0;
/** @var array<int, array{resource, string, string, string, string}> $running by mutant index: process, work directory, output file, mutated file, why */
$running = [];
$next = 0;
$total = count($mutants);
$settle = static function (int $number, string $work, string $outputFile, string $file, string $why, int $status) use ($expected, &$bad): void {
    $output = (string) file_get_contents($outputFile);
    @unlink($outputFile);
    exec('rm -rf ' . escapeshellarg($work));
    $verdict = MutationVerdict::classify($status, $output, $expected);
    if ($verdict === MutationVerdict::SURVIVED) {
        fwrite(STDERR, sprintf("FAIL mutant %d SURVIVED: %s (%s)\n", $number + 1, $why, $file));
        $bad++;

        return;
    }
    if ($verdict === MutationVerdict::INVALID) {
        fwrite(STDERR, sprintf("FAIL mutant %d INVALID: the run is not an ordinary complete assertion failure (an ERROR, a crash, a wrong exit status, a short run or a skip), so it proves nothing (%s, %s)\n", $number + 1, $why, $file));
        $bad++;

        return;
    }
    printf("KILLED mutant %d: %s\n", $number + 1, $why);
};
while ($next < $total || $running !== []) {
    while ($next < $total && count($running) < MUTATION_PARALLELISM) {
        $number = $next++;
        [$file, $search, $replace, $why] = $mutants[$number];
        $work = sys_get_temp_dir() . '/per-cs-kit-mutant-' . bin2hex(random_bytes(5));
        if (!mkdir($work)) {
            fwrite(STDERR, "FAIL: cannot create the disposable directory\n");
            exit(1);
        }
        $copy($work);
        $path = $work . '/' . $file;
        $original = (string) file_get_contents($path);
        if (substr_count($original, $search) !== 1) {
            fwrite(STDERR, sprintf("FAIL mutant %d: the search text no longer matches exactly once in %s (%s)\n", $number + 1, $file, $why));
            $bad++;
            exec('rm -rf ' . escapeshellarg($work));
            continue;
        }
        if (file_put_contents($path, str_replace($search, $replace, $original)) === false) {
            fwrite(STDERR, "FAIL: cannot write mutant $number into $file\n");
            exit(1);
        }
        $outputFile = $work . '.out';
        $pipes = [];
        $process = proc_open(
            [$php, $work . '/tests/run.php'],
            [1 => ['file', $outputFile, 'w'], 2 => ['redirect', 1]],
            $pipes,
            $work,
            ['PATH' => (string) getenv('PATH'), 'PER_CS_KIT_REQUIRE_NO_SKIPS' => '1'],
        );
        if (!is_resource($process)) {
            fwrite(STDERR, "FAIL: cannot start php for mutant $number\n");
            exit(1);
        }
        $running[$number] = [$process, $work, $outputFile, $file, $why];
    }
    foreach ($running as $number => [$process, $work, $outputFile, $file, $why]) {
        $state = proc_get_status($process);
        if ($state['running']) {
            continue;
        }
        $status = $state['exitcode'];
        proc_close($process);
        unset($running[$number]);
        $settle($number, $work, $outputFile, $file, $why, $status);
    }
    usleep(100000);
}

printf("mutants: %d, killed: %d, survived, unmatched or invalid: %d\n", count($mutants), count($mutants) - $bad, $bad);
exit($bad === 0 ? 0 : 1);
