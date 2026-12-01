<?php

declare(strict_types=1);

/**
 * PHP-FIG PER Coding Style 3.1 conformance fixtures 2.0.0.
 *
 * A byte-for-byte superset of 1.0.0. It adds cases where a PER-CS 3.0 tool preset rejects valid
 * 3.1 code or accepts a 3.1 violation, baseline controls that the preset already handles, and the
 * four pipe regression cases documented in §5 of the PHP Coding Style Standard.
 *
 * `rule` names the PER-CS 3.1 section a fixture exercises. `requires` names the lowest PHP version
 * that can parse it; the runner itself supports PHP 8.0 or newer.
 *
 * @return array<string, array{
 *     source: string,
 *     passes: bool,
 *     rule: string,
 *     requires?: string,
 *     review?: array{line: int, case: string, comment: string}
 * }>
 */
return (static function (): array {
    $file = static fn(string $body): string => "<?php\n\ndeclare(strict_types=1);\n\n" . $body . "\n";

    $switch = <<<'FIXTURE'
        switch ($value) {
            case 1:
                echo 'First';
                // COMMENT
            case 2:
                echo 'Second';
                break;
        }
        FIXTURE;

    $reviewedSwitch = static function (string $comment, bool $passes) use ($switch, $file): array {
        return [
            'source' => $file(str_replace('COMMENT', $comment, $switch)),
            'passes' => $passes,
            'rule' => '5.2',
            'review' => ['line' => 6, 'case' => 'case 1:', 'comment' => $comment],
        ];
    };

    $fallThrough = static fn(string $comment): string => $file(str_replace('COMMENT', $comment, $switch));

    $caseSwitch = static fn(string $case): string => $file(<<<FIXTURE
        function decide(int \$a, int \$b): void
        {
            switch (true) {
        {$case}
                    echo 'Matched';
                    break;
            }
        }
        FIXTURE);

    return [
        // 1.0.0 fixtures, unchanged in meaning.
        'fall-through-clear' => [
            'source' => $fallThrough('Falls through intentionally.'),
            'passes' => true,
            'rule' => '5.2',
        ],
        'fall-through-missing' => [
            'source' => $file(
                "switch (\$value) {\n    case 1:\n        echo 'First';\n"
                . "    case 2:\n        echo 'Second';\n        break;\n}",
            ),
            'passes' => false,
            'rule' => '5.2',
        ],
        'fall-through-reviewed' => $reviewedSwitch(
            'The break is left out on purpose so the next case handles the “?” token.',
            true,
        ),
        'fall-through-quoted-question' => $reviewedSwitch('"Does this case continue?"', false),
        'fall-through-arabic' => $reviewedSwitch('نتعمّد تجاوز break حتى تكمل الحالة التالية.', true),
        'fall-through-arabic-question' => $reviewedSwitch('هل نترك break لكي تنتقل الحالة التالية؟', false),
        'fall-through-final-case' => [
            'source' => $file(
                str_replace('break;', '// Falls through intentionally.', str_replace('COMMENT', 'No break', $switch)),
            ),
            'passes' => false,
            'rule' => '5.2',
        ],
        'array-yield-from-valid' => [
            'source' => $file(
                "function sampleValues(): Generator\n{\n    yield from [\n        1,\n        2,\n    ];\n}",
            ),
            'passes' => true,
            'rule' => '11',
        ],
        'array-yield-from-invalid' => [
            'source' => $file(
                "function sampleValues(): Generator\n{\n    yield from\n"
                . "        [\n            1,\n            2,\n        ];\n}",
            ),
            'passes' => false,
            'rule' => '11',
        ],

        // 2.0.0: fall-through wording taken from the PER-CS 3.1 §5.2 examples.
        'fall-through-no-break-example' => ['source' => $fallThrough('No break'), 'passes' => true, 'rule' => '5.2'],
        'fall-through-deliberate-example' => [
            'source' => $fallThrough('Deliberate fall-through'),
            'passes' => true,
            'rule' => '5.2',
        ],

        // 2.0.0: final non-empty case and multi-line case conditions (§5.2).
        'final-case-missing-break' => [
            'source' => $file(
                "switch (\$value) {\n    case 1:\n        echo 'First';\n        break;\n"
                . "    case 2:\n        echo 'Second';\n}",
            ),
            'passes' => false,
            'rule' => '5.2',
        ],
        'final-case-fall-through-comment' => [
            'source' => $file(
                "switch (\$value) {\n    case 1:\n        echo 'First';\n        break;\n"
                . "    case 2:\n        echo 'Second';\n        // no break\n}",
            ),
            'passes' => false,
            'rule' => '5.2',
        ],
        'case-condition-multiline-parenthesized' => [
            'source' => $caseSwitch("        case (\n            \$a === 10\n            && \$b === 20\n        ):"),
            'passes' => true,
            'rule' => '5.2',
        ],
        'case-condition-multiline-bare' => [
            'source' => $caseSwitch("        case \$a === 10\n            && \$b === 20:"),
            'passes' => false,
            'rule' => '5.2',
        ],

        // 2.0.0: pipe operator spacing and placement (§6.2, §6.4). Parsing requires PHP 8.5.
        'pipe-leading-placement' => [
            'source' => $file("\$result = 'value'\n    |> strtoupper(...)\n    |> trim(...);"),
            'passes' => true,
            'rule' => '6.4',
            'requires' => '8.5.0',
        ],
        'pipe-missing-spaces' => [
            'source' => $file("\$result = 'value'|>strtoupper(...);"),
            'passes' => false,
            'rule' => '6.2',
            'requires' => '8.5.0',
        ],
        'pipe-trailing-placement' => [
            'source' => $file("\$result = 'value' |>\n    strtoupper(...);"),
            'passes' => false,
            'rule' => '6.4',
            'requires' => '8.5.0',
        ],

        'pipe-single-line-spacing' => [
            'source' => $file("\$result = 'value' |> strtoupper(...) |> trim(...);"),
            'passes' => true,
            'rule' => '6.2',
            'requires' => '8.5.0',
        ],

        // 2.0.0: the four pipe regression cases documented in PHP Coding Style Standard §5, byte-for-byte.
        'pipe-comment-line-break-trailing' => [
            'source' => $file("\$result = \$source /* Normalize the value.\n    End of note. */ |> trim(...);"),
            'passes' => false,
            'rule' => '6.4',
            'requires' => '8.5.0',
        ],
        'pipe-comment-line-break-leading' => [
            'source' => $file("\$result = \$source /* Normalize the value.\n    End of note. */\n    |> trim(...);"),
            'passes' => true,
            'rule' => '6.4',
            'requires' => '8.5.0',
        ],
        'pipe-multiline-operand-indent' => [
            'source' => $file("\$result = \$provider\n    ->value()\n    |> trim(...);"),
            'passes' => true,
            'rule' => '6.4',
            'requires' => '8.5.0',
        ],
        'pipe-multiline-operand-overindent' => [
            'source' => $file("\$result = \$provider\n    ->value()\n        |> trim(...);"),
            'passes' => false,
            'rule' => '6.4',
            'requires' => '8.5.0',
        ],

        // 2.0.0: anonymous class attributes (§8, §12).
        'anonymous-class-attribute' => [
            'source' => $file("\$example = new\n    #[Marker]\n    class {\n        public int \$value = 1;\n    };"),
            'passes' => true,
            'rule' => '8',
        ],
        'anonymous-class-multiline-attribute' => [
            'source' => $file(
                "\$example = new\n    #[Marker(\n        name: 'value',\n    )]\n"
                . "    #[Other]\n    class {\n        public int \$value = 1;\n    };",
            ),
            'passes' => true,
            'rule' => '8',
        ],
        'anonymous-class-attribute-same-line' => [
            'source' => $file("\$example = new #[Marker] class {\n    public int \$value = 1;\n};"),
            'passes' => false,
            'rule' => '8',
        ],

        // 2.0.0: parameter attributes in a multi-line list (§12.2).
        'parameter-attribute-blank-line' => [
            'source' => $file(
                "function combine(\n    #[Load(context: 'foo')]\n    string \$foo,\n\n"
                . "    #[LoadProxy(context: 'bar')]\n    string \$bar,\n): string {\n    return \$foo . \$bar;\n}",
            ),
            'passes' => true,
            'rule' => '12.2',
        ],
        'parameter-attribute-inline-multiline' => [
            'source' => $file(
                "function combine(\n    #[Load(context: 'foo')] string \$foo,\n"
                . "    #[LoadProxy(context: 'bar')]\n    string \$bar,\n): string {\n    return \$foo . \$bar;\n}",
            ),
            'passes' => false,
            'rule' => '12.2',
        ],
    ];
})();
