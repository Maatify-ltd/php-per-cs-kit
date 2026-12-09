<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Identifiers of the checks a complete PER-CS 3.1 verification must run.
 *
 * The list is the single place that states what "complete" means for the composed command; callers cannot supply their own. A report refuses an
 * identifier that is not in this list, and a check that did not run to completion keeps the report incomplete (a non-success), so no run can end
 * as compliant while any identifier is missing (the verdict is then the worst outcome of the findings plus an Unresolved incompleteness finding).
 * See docs/implementation/PHASE4_OBLIGATION_LEDGER.md for the obligation behind each identifier.
 */
final class RequiredChecks
{
    /** Source inventory: capture of the PHP files below the roots, which establishes the scope; parsing belongs to the other checks (implemented). */
    public const string SOURCE_INVENTORY = 'source-inventory';

    /** Exact non-whitespace token comparison used to prove a rewrite is whitespace only (implemented). */
    public const string TOKEN_COMPARISON = 'token-comparison';

    /**
     * Strategy A: the mechanical part of switch, termination and fall-through claim verification replacing `no_break_comment`
     * (implemented in P4-02). It proves structure, termination, position, a required clear or exactly reviewed claim and the
     * contradictions its closed tests establish; the meaning of free prose stays with ordinary code review (DEC-009, carried forward from DEC-008).
     */
    public const string SWITCH_CASE_VERIFICATION = 'switch-case-verification';

    /**
     * Strategy B lane for `class_definition` with exact structural edits and complete accounting (implemented in P4-03 as
     * `StrategyBLane` over `FixerLane::ClassDefinition`; counted by the composed command `per-cs-kit check` since P4-04).
     */
    public const string CLASS_DEFINITION_LANE = 'class-definition-lane';

    /**
     * Strategy B lane for `method_argument_space` with exact structural edits and complete accounting (implemented in P4-03
     * as `StrategyBLane` over `FixerLane::MethodArgumentSpace`; counted by the composed command since P4-04).
     */
    public const string METHOD_ARGUMENT_SPACE_LANE = 'method-argument-space-lane';

    /**
     * Supplemental checks for the baseline false negatives: pipe spacing, placement and indent, the anonymous-class
     * attribute (PER-CS 3.1 sections 8 and 12.2), the multi-line `yield from` array and the layout of multi-line short arrays
     * (section 11), protected enum members (section 9) and attributes (sections 12.1 to 12.3), implemented in P4-03
     * in `src/Supplemental/` for the stated obligations only. It is not verification of those sections as a whole;
     * remaining coverage is listed in the Phase 4 ledger. Undecidable shapes are Unresolved, never accepted; see
     * docs/evidence/phase-4/p4-03/.
     */
    public const string SUPPLEMENTAL_BASELINE_GAPS = 'supplemental-baseline-gaps';

    /**
     * Every remaining rule of the unmodified `@PER-CS3x0` base preset, run through the composed command so that the
     * rules this kit does not override still count toward the verdict. P4-03 delivered the internal component
     * (`FixerLane::OtherRules`: the preset without the three displaced rules must make no change); since P4-04 the composed
     * command counts it as this public check (`FixerLane::OtherRules` itself has no required check: its `requiredCheck()` is null).
     */
    public const string BASE_PRESET_LANE = 'base-preset-lane';

    /**
     * Real PHP syntax and compile validation of every source at the composed boundary. TOKEN_PARSE is only the
     * engine's grammar parse: it accepts sources that fail compilation (`break;` outside a loop, a duplicate
     * parameter), so it cannot stand in for this check. Implemented in P4-04 by `Cli\PhpSyntaxValidator` (`php -l` of the
     * exact captured bytes, on the host PHP, never executing the code).
     */
    public const string PHP_SYNTAX_VALIDATION = 'php-syntax-validation';

    /**
     * Returns every check identifier a complete verification requires, in a fixed order.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::SOURCE_INVENTORY,
            self::TOKEN_COMPARISON,
            self::SWITCH_CASE_VERIFICATION,
            self::CLASS_DEFINITION_LANE,
            self::METHOD_ARGUMENT_SPACE_LANE,
            self::SUPPLEMENTAL_BASELINE_GAPS,
            self::BASE_PRESET_LANE,
            self::PHP_SYNTAX_VALIDATION,
        ];
    }
}
