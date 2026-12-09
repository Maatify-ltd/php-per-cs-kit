<?php

declare(strict_types=1);

// P5-01: obligation cases that the shared suite 2.0.0 does not contain, one accepted and one rejected form per supplemental gap
// that the kit must cover itself (the arrays, the attributes, the enum visibility, the pipe and the yield-from ranges), run through
// the actual composed command by scripts/qualify-composed-obligations.php. Each rejected case names the Violation code the real
// command must report for it. The sources are written for this file; none is copied from the suite or from a donor.
// Format: id => [expected accept (bool), obligation, expected code (rejected cases only), source, lowest PHP that parses it (optional)].
$file = static fn(string $body): string => "<?php\n\ndeclare(strict_types=1);\n\n" . $body . "\n";

return [
    'array-valid' => [true, '§ arrays: each value on its own line, opener and closer on their own lines', '', $file("\$list = [\n    1,\n    2,\n];")],
    'array-first-value-same-line' => [false, '§ arrays: no value on the opener line', 'ARRAY_FIRST_VALUE_SAME_LINE', $file("\$list = [1,\n    2,\n];")],
    'array-two-values-one-line' => [false, '§ arrays: one value per line', 'ARRAY_MULTIPLE_VALUES_ON_LINE', $file("\$list = [\n    1, 2,\n];")],
    'array-closer-not-on-next-line' => [false, '§ arrays: the closer on the line after the last value', 'ARRAY_CLOSER_NOT_ON_NEXT_LINE', $file("\$list = [\n    1,\n    2];")],
    'enum-valid' => [true, '§ enum: public members', '', $file("enum Suit\n{\n    case Hearts;\n\n    public function label(): string\n    {\n        return 'h';\n    }\n}")],
    'enum-protected-member' => [false, '§ enum: no protected member', 'ENUM_PROTECTED_MEMBER', $file("enum Suit\n{\n    case Hearts;\n\n    protected function label(): string\n    {\n        return 'h';\n    }\n}")],
    'attribute-valid' => [true, '§ attributes: each on its own line before a class', '', $file("#[Attribute]\nfinal class Marker\n{\n    public const NAME = 'm';\n}")],
    'attribute-same-line' => [false, '§ attributes: not on the declaration line', 'ATTRIBUTE_NOT_OWN_LINE', $file("#[Attribute] final class Marker\n{\n    public const NAME = 'm';\n}")],
    'attribute-parameter-valid' => [true, '§12.2 parameter attributes standing alone in a multi-line list', '', $file("function f(\n    #[SensitiveParameter]\n    string \$secret,\n    int \$n,\n): void {\n    echo \$secret, \$n;\n}")],
    'pipe-valid' => [true, '§6 pipe: spaces around the operator and leading placement', '', $file("\$r = \$a\n    |> strtoupper(...)\n    |> trim(...);"), '8.5.0'],
    'pipe-no-spaces' => [false, '§6.2 pipe: spaces around the operator', 'PIPE_SPACING', $file("\$r = \$a|>trim(...);"), '8.5.0'],
    'pipe-trailing' => [false, '§6.4 pipe: the operator starts the continuation line', 'PIPE_TRAILING_PLACEMENT', $file("\$r = \$a |>\n    trim(...);"), '8.5.0'],
    'yield-from-valid' => [true, '§ yield from: an array opener on the keyword line', '', $file("function g(): Generator\n{\n    yield from [\n        1,\n        2,\n    ];\n}")],
    'yield-from-opener-own-line' => [false, '§ yield from: not an own-line array opener', 'YIELD_FROM_ARRAY_OPENER_OWN_LINE', $file("function g(): Generator\n{\n    yield from\n    [\n        1,\n    ];\n}")],
];
