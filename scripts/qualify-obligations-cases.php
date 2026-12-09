<?php

declare(strict_types=1);

// P5-01: the obligation cases of the composed-command qualification, run through the ACTUAL installed command by
// scripts/qualify-composed-obligations.php. Sections:
//
//   'specimens'  the 25 Phase 3 paired and mixed specimens (docs/evidence/phase-3/probes and mixed). Each rejected specimen names
//                the obligation it must be rejected for: a finding of a given kind, code and, where the code is shared by several
//                rules (the generic strategy B codes), the rule the message names. A rejection for any other reason is not proof.
//   'gaps'       cases written for this unit, one accepted and one rejected form per reachable diagnostic code of the supplemental
//                checks and of the switch checker, so that every code is reconciled one by one (the table of the evidence).
//
// A case: [outcome, obligation, expected findings, source, lowest PHP that parses it, records].
//   outcome   'accept' (exit 0, no finding), 'violation' (exit 8), 'unresolved' (exit 3, no Violation and no Error), 'error' (exit 2) or
//             'parse-error' (source the PHP of the run cannot parse: a coherent Error with the run marked incomplete, never Accepted).
//   expected findings: a list of `V:CODE` / `U:CODE` / `E:CODE` entries, optionally `V:CODE~text` where the message must also
//             contain text. All of them must be present; additional legitimate findings (the retained base rule, a second
//             obligation of the same source) are allowed and recorded, and never replace the expected ones.
//   records   optional review-record lines (tab separated, the path column is `src/case.php`), exactly the records of the
//             DEC-009 contract; a record is evidence for one occurrence and never overrides a mechanical finding.
// Sources are written for this file (adapted from the component tests, none copied from the suite or a donor).

$file = static fn(string $body): string => "<?php\n\ndeclare(strict_types=1);\n\n" . $body . "\n";
$class = "\nfinal class C\n{\n    public int \$p = 1;\n}";
$sw = static fn(string $body): string => $file("switch (\$v) {\n" . $body . '}');
$lines = static fn(string ...$line): string => implode("\n", $line);
$rec = static fn(int $line, string ...$fields): string => implode("\t", ['src/case.php', (string) $line, ...$fields]) . "\n";

$specimens = [
    // class_definition (§4.1, §8): the real tool's retained rule, judged by the strategy B lane.
    'probes/cd-valid-extends-implements' => ['accept'],
    'probes/cd-valid-multiline-implements' => ['accept'],
    'probes/cd-valid-anonymous-args' => ['accept'],
    'probes/cd-invalid-anonymous-keyword-spacing' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule']],
    'probes/cd-invalid-anonymous-space-before-parenthesis' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule']],
    'probes/cd-invalid-first-item-same-line' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule']],
    'probes/cd-invalid-keyword-spacing' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule']],
    'probes/cd-invalid-two-per-line' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule']],
    // method_argument_space (§4.5, §4.7, §12.2).
    'probes/mas-valid-call' => ['accept'],
    'probes/mas-valid-multiline-call' => ['accept'],
    'probes/mas-valid-param-attribute-standalone' => ['accept'],
    'probes/mas-invalid-declaration-spacing' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    'probes/mas-invalid-multiple-spaces-after-comma' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    'probes/mas-invalid-no-space-after-comma' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    'probes/mas-invalid-partly-multiline-call' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    'probes/mas-invalid-space-before-comma' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    // Mixed: a false-positive pattern beside a real violation of the same rule, a valid pattern alone, and the switch obligations.
    'mixed/M1-fp-attribute-plus-real-anonymous-class-spacing' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule']],
    'mixed/M2-fp-blank-line-plus-adjacent-argument-spacing' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    'mixed/M3-clear-comment-plus-missing-comment-in-same-switch' => ['violation', ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED']],
    'mixed/M4-fp-attribute-plus-bad-indentation-inside-attribute' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule', 'V:STRATEGY_B_BASE_RULE_DIFFERENCE']],
    'mixed/M5-several-false-positives-only' => ['accept'],
    'mixed/M6-fp-pattern-with-two-blank-lines' => ['violation', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule']],
    'mixed/M7-fall-through-comment-on-the-final-case' => ['violation', ['V:SWITCH_CLAIM_ON_FINAL_CASE', 'V:SWITCH_FINAL_CASE_UNTERMINATED']],
    'mixed/M8-question-comment-is-not-clear' => ['violation', ['V:SWITCH_CLAIM_NOT_CLEAR']],
    'mixed/M9-comment-not-adjacent-to-the-case-boundary' => ['violation', ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED', 'V:SWITCH_CLAIM_MISPLACED']],
];

$gaps = [
    // ---- arrays ----
    'array-valid' => ['accept', '§ arrays: opener and closer on their own lines, one value per line', [], $file("\$list = [\n    1,\n    2,\n];")],
    'array-first-value-same-line' => ['violation', '§ arrays: no value on the opener line', ['V:ARRAY_FIRST_VALUE_SAME_LINE'], $file("\$list = [1,\n    2,\n];")],
    'array-two-values-one-line' => ['violation', '§ arrays: one value per line', ['V:ARRAY_MULTIPLE_VALUES_ON_LINE'], $file("\$list = [\n    1, 2,\n];")],
    'array-closer-not-on-next-line' => ['violation', '§ arrays: the closer on the line after the last value', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], $file("\$list = [\n    1,\n    2];")],
    'array-opener-own-line' => ['violation', '§ arrays: the opening bracket stays on the line of its operator', ['V:ARRAY_OPENER_OWN_LINE'], $file("\$list =\n[\n    1,\n    2,\n];")],
    // ---- enum ----
    'enum-valid' => ['accept', '§ enum: public members', [], $file("enum Suit\n{\n    case Hearts;\n\n    public function label(): string\n    {\n        return 'h';\n    }\n}")],
    'enum-protected-member' => ['violation', '§ enum: no protected member', ['V:ENUM_PROTECTED_MEMBER'], $file("enum Suit\n{\n    case Hearts;\n\n    protected function label(): string\n    {\n        return 'h';\n    }\n}")],
    // ---- attributes (§12.1, §12.2, §12.3) ----
    'attribute-valid' => ['accept', '§12 attribute on its own line before a declaration', [], $file("#[Attribute]\nfinal class Marker\n{\n    public const NAME = 'm';\n}")],
    'attribute-not-own-line' => ['violation', '§12.2 attribute on its own line', ['V:ATTRIBUTE_NOT_OWN_LINE'], $file("#[Attribute] final class Marker\n{\n    public const NAME = 'm';\n}")],
    'attribute-blank-line' => ['violation', '§12.2 no blank line after an attribute', ['V:ATTRIBUTE_BLANK_LINE'], $file("#[A]\n\nfinal class C\n{\n    public int \$p = 1;\n}")],
    'attribute-docblock-after' => ['violation', '§12.2 the docblock before the attributes', ['V:ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], $file("#[A]\n/** Doc. */" . $class)],
    'attribute-docblock-first' => ['accept', '§12.2 docblock, then attributes', [], $file("/** Doc. */\n#[A]" . $class)],
    'attribute-empty-parentheses' => ['violation', '§12.1 omit empty parentheses', ['V:ATTRIBUTE_EMPTY_PARENTHESES'], $file('#[A()]' . $class)],
    'attribute-comma-spacing' => ['violation', '§12.3 compound attribute: a comma and one space', ['V:ATTRIBUTE_COMMA_SPACING'], $file('#[A,B]' . $class)],
    'attribute-list-split' => ['violation', '§12.3 compound attribute: not split across lines', ['V:ATTRIBUTE_LIST_SPLIT_IN_BLOCK'], $file("#[A,\n    B]" . $class)],
    'attribute-split-arguments-not-alone' => ['violation', '§12.3 split arguments stand alone in their block', ['V:ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE'], $file("#[B, A(\n    1,\n    2,\n)]" . $class)],
    'attribute-compound-valid' => ['accept', '§12.3 compound attribute: one line, comma and space', [], $file('#[A, B(1)]' . $class)],
    'attribute-split-arguments-valid' => ['accept', '§12.3 split arguments alone in their block', [], $file("#[A(\n    1,\n    2,\n)]" . $class)],
    'attribute-parameter-valid' => ['accept', '§12.2 parameter attributes standing alone in a multi-line list', [], $file("function f(\n    #[SensitiveParameter]\n    string \$secret,\n    int \$n,\n): void {\n    echo \$secret, \$n;\n}")],
    'attribute-parameter-inline-valid' => ['accept', '§12.2 inline parameter attributes in a single-line list', [], $file("function f(#[A] int \$a, #[B] int \$b): void\n{\n    echo \$a, \$b;\n}")],
    'attribute-parameter-inline-spacing' => ['violation', '§12.2 one space after an inline parameter attribute', ['V:ATTRIBUTE_PARAMETER_INLINE_SPACING'], $file("function f(#[A]  int \$a): void\n{\n    echo \$a;\n}")],
    'attribute-parameter-not-own-line' => ['violation', '§12.2 parameter attribute on its own line in a split list', ['V:ATTRIBUTE_PARAMETER_NOT_OWN_LINE'], $file("function f(\n    #[A] int \$a,\n    int \$b,\n): void {\n    echo \$a, \$b;\n}")],
    'attribute-parameter-indent' => ['violation', '§12.2 parameter attribute indentation', ['V:ATTRIBUTE_PARAMETER_INDENT'], $file("function f(\n    #[A]\n        int \$a,\n): void {\n    echo \$a;\n}")],
    'attribute-parameter-undecided' => ['violation', '§12.2 an indentation that begins inside a comment is undecided, never proven', ['U:ATTRIBUTE_INDENT_UNDECIDED', 'V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'], $file("function f(\n    #[A]\n    /* a\n b */ int \$a,\n): void {\n    echo \$a;\n}")],
    'attribute-unsupported' => ['violation', '§12 a docblock in the constructor arguments of an anonymous class is Unresolved (the retained base rule reports the layout beside it)', ['U:ATTRIBUTE_UNSUPPORTED', 'V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule', 'V:STRATEGY_B_BASE_RULE_DIFFERENCE'], $file("/** Doc. */\n\n\$o = new\n    #[A]\n    class(/** Own. */ 1) {\n    };")],
    // ---- anonymous classes (§8, §12.2) ----
    'anonymous-valid' => ['accept', '§8 attribute on the line after new, declaration on its own line', [], $file("\$o = new\n    #[Marker]\n    class {};")],
    'anonymous-attribute-on-new-line' => ['violation', '§8 the attribute does not share the line of new', ['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE'], $file("\$o = new #[Marker]\n    #[Other]\n    class {};")],
    'anonymous-attribute-not-next-line' => ['violation', '§8 the first attribute starts on the line directly after new', ['V:ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE'], $file("\$o = new\n\n    #[Marker]\n    class {};")],
    'anonymous-attribute-indent' => ['violation', '§8 attributes indented once from the line of new', ['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], $file("\$o = new\n  #[Marker]\n  class {};")],
    'anonymous-declaration-same-line' => ['violation', '§8 the declaration starts on a new line', ['V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], $file("\$o = new\n    #[Marker] class {};")],
    'anonymous-declaration-indent' => ['violation', '§8 the declaration keeps the attribute indentation', ['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], $file("\$o = new\n    #[Marker]\n  class {};")],
    'anonymous-attribute-shared-line' => ['violation', '§12.2 separate attribute blocks on separate lines', ['V:ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE'], $file("\$o = new\n    #[A] #[B]\n    class {};")],
    'anonymous-attribute-blank-line' => ['violation', '§12.2 no blank line between attribute blocks', ['V:ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE'], $file("\$o = new\n    #[A]\n\n    #[B]\n    class {};")],
    'anonymous-docblock-blank-line' => ['violation', '§12.2 no blank line between the docblock and the attributes of an anonymous class', ['V:ATTRIBUTE_BLANK_LINE'], $file("/** Attached. */\n\n\$o = new\n    #[A]\n    class {\n    };")],
    'anonymous-indent-undecided' => ['violation', '§8 an indentation that begins inside a comment is undecided, never proven', ['U:ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED', 'V:ATTRIBUTE_NOT_OWN_LINE'], $file("\$o = new\n    #[A]\n    /* a\n b */ #[B]\n    class {};")],
    'anonymous-declaration-undecided' => ['unresolved', '§8 a declaration indentation that begins inside a comment is undecided, never proven', ['U:ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED'], $file("\$x = new\n    #[A]\n    /* comment\n     */ class {};")],
    // ---- pipe (§6, PHP 8.5 syntax) ----
    'pipe-valid' => ['accept', '§6 pipe: spaces around the operator and leading placement', [], $file("\$r = \$a\n    |> strtoupper(...)\n    |> trim(...);"), '8.5.0'],
    'pipe-no-spaces' => ['violation', '§6.2 pipe: spaces around the operator', ['V:PIPE_SPACING'], $file('$r = $a|>trim(...);'), '8.5.0'],
    'pipe-trailing' => ['violation', '§6.4 pipe: the operator starts the continuation line', ['V:PIPE_TRAILING_PLACEMENT'], $file("\$r = \$a |>\n    trim(...);"), '8.5.0'],
    'pipe-comment-line-break' => ['violation', '§6.4 pipe: placement after a multi-line block comment', ['V:PIPE_LEADING_PLACEMENT'], $file("\$r = \$a /* note\n    more */ |> trim(...);"), '8.5.0'],
    'pipe-continuation-indent' => ['violation', '§6.4 pipe: continuation indent', ['V:PIPE_CONTINUATION_INDENT'], $file("\$r = \$a\n        |> trim(...);"), '8.5.0'],
    'pipe-indent-undecided' => ['unresolved', '§6.4 an indentation that begins inside a comment is undecided, never proven', ['U:PIPE_INDENT_UNDECIDED'], $file("/* a\n */ \$r = \$s\n    |> trim(...);"), '8.5.0'],
    // ---- yield from (§11) ----
    'yield-from-valid' => ['accept', '§11 yield from: an array opener on the keyword line', [], $file("function g(): Generator\n{\n    yield from [\n        1,\n        2,\n    ];\n}")],
    'yield-from-opener-own-line' => ['violation', '§11 yield from: not an own-line array opener', ['V:YIELD_FROM_ARRAY_OPENER_OWN_LINE'], $file("function g(): Generator\n{\n    yield from\n    [\n        1,\n    ];\n}")],
    // ---- switch (§5.2): the strategy A checker, with exact records (DEC-009) ----
    'switch-unrecognized-wording' => ['violation', '§5.2 a fall-through form outside the closed wording needs its record', ['V:SWITCH_CLAIM_UNRECOGNIZED_WORDING'], $sw("    case 1:\n        echo 'x';\n        // Falls through to the next case.\n    case 2:\n        break;\n")],
    'switch-unrecognized-wording-recorded' => ['accept', '§5.2 the same wording with its exact record is accepted for that occurrence only', [], $sw("    case 1:\n        echo 'x';\n        // Falls through to the next case.\n    case 2:\n        break;\n"), '', $rec(6, 'case 1:', 'Falls through to the next case.')],
    'switch-record-wrong-occurrence' => ['violation', '§5.2 a record for another occurrence authorizes nothing and is reported unused', ['U:RECORD_UNUSED', 'V:SWITCH_CLAIM_UNRECOGNIZED_WORDING'], $sw("    case 1:\n        echo 'x';\n        // Falls through to the next case.\n    case 2:\n        break;\n"), '', $rec(7, 'case 1:', 'Falls through to the next case.')],
    'switch-record-malformed' => ['error', '§5.2 a malformed record is an Error, never ignored', ['E:RECORD_MALFORMED'], $sw("    case 1:\n        break;\n"), '', "src/case.php\tnot-a-line\n"],
    'switch-record-duplicate' => ['error', '§5.2 a duplicate record is an Error, never ignored', ['E:RECORD_DUPLICATE'], $sw("    case 1:\n        break;\n"), '', $rec(6, 'case 1:', 'x') . $rec(6, 'case 1:', 'x')],
    'switch-claim-contradicted' => ['unresolved', '§5.2 a contradictory neighbor of a claim is Unresolved (witness 2)', ['U:SWITCH_CLAIM_CONTRADICTED'], $sw("    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Break here.\n    case 2:\n        break;\n")],
    'switch-claim-contradicted-recorded' => ['unresolved', '§5.2 a context record never waives a contradiction (witness 2)', ['U:SWITCH_CLAIM_CONTRADICTED', 'U:RECORD_UNUSED'], $sw("    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Break here.\n    case 2:\n        break;\n"), '', $rec(6, 'case 1:', 'Deliberate fall-through.', 'Break here.')],
    'switch-claim-opposes-next-case' => ['unresolved', '§5.2 a claim that opposes the next case is not attested by its own record (witness 3)', ['U:SWITCH_CLAIM_OPPOSES'], $sw("    case 1:\n        echo 'x';\n        // We intentionally omit the break so the next case is skipped.\n    case 2:\n        break;\n"), '', $rec(6, 'case 1:', 'We intentionally omit the break so the next case is skipped.')],
    'switch-context-unresolved' => ['unresolved', '§5.2 a neighbor with an avoidance verb needs an exact context record', ['U:SWITCH_CONTEXT_UNRESOLVED'], $sw("    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // A helper can return here before the next case reads its data.\n    case 2:\n        break;\n")],
    'switch-context-recorded' => ['accept', '§5.2 the exact context record resolves that neighbor for that occurrence', [], $sw("    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // A helper can return here before the next case reads its data.\n    case 2:\n        break;\n"), '', $rec(6, 'case 1:', 'Deliberate fall-through.', 'A helper can return here before the next case reads its data.')],
    'switch-claim-on-terminating-case' => ['unresolved', '§5.2 a claim on a case that always terminates is Unresolved', ['U:SWITCH_CLAIM_ON_TERMINATING_CASE'], $sw("    case 1:\n        echo 'x';\n        break;\n        // no break\n    case 2:\n        break;\n")],
    'switch-termination-undecided' => ['unresolved', '§5.2 an unanalysable final case is undecided, never a clean termination', ['U:SWITCH_TERMINATION_UNDECIDED'], $sw("    default:\n        while (\$a) {\n            break;\n        }\n")],
    'switch-unreachable-code' => ['unresolved', '§5.2 code after an unconditional terminator is not excused by a claim', ['U:SWITCH_UNREACHABLE_CODE'], $sw("    case 1:\n        return 1;\n        echo 'dead';\n    case 2:\n        break;\n")],
    'switch-unsupported-comment-form' => ['unresolved', '§5.2 a claim in a multi-line block comment is unsupported, not a violation', ['U:SWITCH_UNSUPPORTED_COMMENT_FORM'], $sw("    case 1:\n        echo 'x';\n        /* The previous note.\n           Deliberate fall-through. */\n    case 2:\n        break;\n")],
    'switch-unsupported-syntax' => ['unresolved', '§5.2 a goto label is never turned into success by a claim', ['U:SWITCH_UNSUPPORTED_SYNTAX'], $sw("    case 1:\n        done:\n        echo 'x';\n        // Deliberate fall-through.\n    case 2:\n        break;\n")],
    'switch-final-case-unterminated' => ['violation', '§5.2 the final non-empty case terminates', ['V:SWITCH_FINAL_CASE_UNTERMINATED'], $sw("    case 1:\n        break;\n    case 2:\n        echo 'x';\n")],
    'switch-claim-on-final-case' => ['violation', '§5.2 no fall-through claim on the final case', ['V:SWITCH_CLAIM_ON_FINAL_CASE'], $sw("    case 1:\n        break;\n    case 2:\n        echo 'x';\n        break;\n        // no break\n")],
    // ---- the surfaces P4-04 left not examined (F11-04): each is a conforming case that is Accepted and nonconforming cases that are
    //      rejected, through the actual command. The cause is the rule that the retained preset configuration applies, observed here and
    //      not assumed: the strategy B lane reports a rejected layout either as a difference of the base preset (STRATEGY_B_BASE_RULE_DIFFERENCE,
    //      whitespace only) or, for an argument list, as the method_argument_space rule or a token difference (a comma or the array form). ----
    // §11 arrays: each subsequent line is indented once; the closing bracket on the next line after the last value.
    'array-indent-valid' => ['accept', '§11 nested multi-line array, each line indented once', [], $file($lines('$list = [', '    1,', '    [', '        2,', '    ],', '];'))],
    'array-indent-spec-example' => ['accept', '§11 the example of the specification', [], $file($lines('$arr1 = [\'single\', \'line\', \'declaration\'];', '', '$arr2 = [', '    \'multi\',', '    \'line\',', '    \'declaration\',', '    [\'values\' => 1, 5, 7],', '    [', '        \'nested\',', '        \'array\',', '    ],', '];'))],
    'array-indent-too-deep' => ['violation', '§11 a subsequent line indented more than once', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('$list = [', '        1,', '        2,', '];'))],
    'array-indent-too-shallow' => ['violation', '§11 a subsequent line not indented', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('$list = [', '1,', '2,', '];'))],
    'array-indent-closer' => ['violation', '§11 the closing bracket indented with the values', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('$list = [', '    1,', '    2,', '    ];'))],
    'array-indent-nested' => ['violation', '§11 a nested array not indented once more', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('$list = [', '    1,', '    [', '    2,', '    ],', '];'))],
    // §11 arrays MUST be declared using the short array syntax.
    'array-short-syntax-valid' => ['accept', '§11 the short array syntax', [], $file('$list = [1, 2];')],
    'array-long-form' => ['violation', '§11 the long array( form is rejected', ['V:STRATEGY_B_TOKEN_DIFFERENCE~T_ARRAY "array" became'], $file('$list = array(1, 2);')],
    'array-long-form-multiline' => ['violation', '§11 the long array( form split across lines is rejected', ['V:STRATEGY_B_TOKEN_DIFFERENCE~T_ARRAY "array" became'], $file($lines('$list = array(', '    1,', '    2,', ');'))],
    // §12.3 the arguments of an attribute split across lines follow the rules of multi-line function calls (§4.7).
    'attribute-arguments-valid' => ['accept', '§12.3 a multi-line attribute argument list: one argument per line, trailing comma, closer on its own line', [], $file($lines('#[Complex(', "    prop: 'val',", '    other: 5,', ')]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-arguments-method-valid' => ['accept', '§12.3 the same on a method, beside two further blocks (the specification example)', [], $file($lines('final class T', '{', '    #[Complex(', "        prop: 'val',", '        other: 5,', '    )]', '    #[Other, Stuff]', '    public function f(): int', '    {', '        return 1;', '    }', '}'))],
    'attribute-arguments-two-per-line' => ['violation', '§12.3 two arguments on one line of a split list', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'], $file($lines('#[Complex(', "    prop: 'val', other: 5,", ')]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-arguments-closer-same-line' => ['violation', '§12.3 the closing parenthesis on the line of the last argument', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'], $file($lines('#[Complex(', "    prop: 'val',", '    other: 5,)]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-arguments-first-on-opener' => ['violation', '§12.3 the first argument on the line of the opening parenthesis', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'], $file($lines("#[Complex(prop: 'val',", '    other: 5,', ')]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-arguments-no-trailing-comma' => ['violation', '§12.3 and §2.6 a split list without the trailing comma', ['V:STRATEGY_B_TOKEN_DIFFERENCE~became ,'], $file($lines('#[Complex(', "    prop: 'val',", '    other: 5', ')]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-arguments-indent' => ['violation', '§12.3 the arguments of a split list indented more than once', ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'], $file($lines('#[Complex(', "        prop: 'val',", '        other: 5,', ')]', 'final class T', '{', '    public int $p = 1;', '}'))],
    // §12.1 the name follows `#[` with no space; `]` follows the last character with no preceding space.
    'attribute-delimiters-valid' => ['accept', '§12.1 no space inside the attribute block delimiters', [], $file($lines('#[Foo, Bar(1)]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-space-after-opener' => ['violation', '§12.1 a space after #[', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('#[ Foo]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-space-before-closer' => ['violation', '§12.1 a space before ] after the name', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('#[Foo ]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-space-before-closer-arguments' => ['violation', '§12.1 a space before ] after the closing parenthesis', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('#[Foo(1) ]', 'final class T', '{', '    public int $p = 1;', '}'))],
    'attribute-space-inside-parentheses' => ['violation', '§12.1 and §4.7 spaces inside the argument parentheses', ['V:STRATEGY_B_BASE_RULE_DIFFERENCE~whitespace edits'], $file($lines('#[Foo( 1 )]', 'final class T', '{', '    public int $p = 1;', '}'))],
    // ---- the codes that need source the engine cannot parse (§5.3 of the evidence): the grammar-rejected specimens of the component
    //      tests, through the command. The command stops at the parse failure with the run marked incomplete and never Accepted; the
    //      component diagnostics (ARRAY_UNSUPPORTED, ENUM_UNSUPPORTED, ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED, PIPE_UNBALANCED_STRUCTURE,
    //      YIELD_FROM_UNSUPPORTED) are proved by the component tests alone. ----
    'grammar-array-unestablished-owner' => ['parse-error', 'a brace the structure does not establish before a multi-line bracket group', [], $file($lines('$x = 1 {', '}', '[1,', '    2];'))],
    'grammar-enum-without-body' => ['parse-error', 'an enum whose body does not open', [], $file('enum Suit')],
    'grammar-anonymous-attribute-unclosed' => ['parse-error', 'an unclosed attribute block after new', [], $file($lines('$o = new', '    #[Marker', '    class {};'))],
    'grammar-anonymous-attribute-dangling' => ['parse-error', 'attributes after new that no class declaration follows', [], $file($lines('$o = new', '    #[Marker]', '    Foo;'))],
    'grammar-pipe-unbalanced' => ['parse-error', 'a pipe after an unbalanced closing parenthesis', [], $file($lines('$r = $a', '    )', '    |> f(...);'))],
    'grammar-yield-from-without-operand' => ['parse-error', 'yield from without an operand', [], $file('yield from')],
    'grammar-yield-from-array-unclosed' => ['parse-error', 'yield from with an array literal that is not closed', [], $file($lines('yield from [', '    1,'))],
    // RECORD_AMBIGUOUS is reachable on parsable source: one record cannot attest two occurrences on one source line (the layout of the
    // line is also a base preset difference, kept beside the Unresolved result).
    'record-ambiguous' => ['violation', '§5.2 one record cannot authorize two distinct occurrences on one line', ['U:RECORD_AMBIGUOUS', 'V:STRATEGY_B_BASE_RULE_DIFFERENCE'], $file("switch (\$a) { case 1: echo 'x'; /* Left out on purpose so the next case handles it. */ case 2: break; } switch (\$b) { case 1: echo 'x'; /* Left out on purpose so the next case handles it. */ case 2: break; }"), '', $rec(5, 'case 1:', 'Left out on purpose so the next case handles it.')],
];

return ['specimens' => $specimens, 'gaps' => $gaps];
