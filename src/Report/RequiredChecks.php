<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Identifiers of the checks a complete PER-CS 3.1 verification must run, and which of them exist yet.
 *
 * The list is the single place that states what "complete" means for the composed command; callers cannot supply their own. A check that is required
 * but not implemented keeps every report incomplete, so no run can end as compliant before the check set is whole.
 * See docs/implementation/PHASE4_OBLIGATION_LEDGER.md for the obligation behind each identifier.
 */
final class RequiredChecks
{
    /** Source inventory and tokenization of every PHP file (implemented). */
    public const string SOURCE_INVENTORY = 'source-inventory';

    /** Exact non-whitespace token comparison used to prove a rewrite is whitespace only (implemented). */
    public const string TOKEN_COMPARISON = 'token-comparison';

    /**
     * Strategy A: the mechanical part of switch, termination and fall-through claim verification replacing `no_break_comment`
     * (implemented in P4-02). It proves structure, termination, position, a required clear or exactly reviewed claim and the
     * contradictions its closed tests establish; the meaning of free prose stays with ordinary code review (DEC-008).
     */
    public const string SWITCH_CASE_VERIFICATION = 'switch-case-verification';

    /**
     * Strategy B lane for `class_definition` with exact structural edits and complete accounting (implemented in P4-03 as
     * `StrategyBLane` over `FixerLane::ClassDefinition`; the composed command that wires it to the verdict is P4-04).
     */
    public const string CLASS_DEFINITION_LANE = 'class-definition-lane';

    /**
     * Strategy B lane for `method_argument_space` with exact structural edits and complete accounting (implemented in P4-03
     * as `StrategyBLane` over `FixerLane::MethodArgumentSpace`; the composed command is P4-04).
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
     * rules this kit does not override still count toward the verdict. P4-03 delivers the internal component
     * (`FixerLane::OtherRules`: the preset without the three displaced rules must make no change); this check stays open
     * until the composed command wires it (planned P4-04).
     */
    public const string BASE_PRESET_LANE = 'base-preset-lane';

    /**
     * Real PHP syntax and compile validation of every source at the composed boundary. TOKEN_PARSE is only the
     * engine's grammar parse: it accepts sources that fail compilation (`break;` outside a loop, a duplicate
     * parameter), so it cannot stand in for this check (planned P4-04).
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

    /**
     * Returns the identifiers that are implemented in this revision, in the same fixed order.
     *
     * @return list<string>
     */
    public static function implemented(): array
    {
        return [
            self::SOURCE_INVENTORY,
            self::TOKEN_COMPARISON,
            self::SWITCH_CASE_VERIFICATION,
            self::CLASS_DEFINITION_LANE,
            self::METHOD_ARGUMENT_SPACE_LANE,
            self::SUPPLEMENTAL_BASELINE_GAPS,
        ];
    }
}
