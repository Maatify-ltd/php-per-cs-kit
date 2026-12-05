<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Report\RequiredChecks;

/**
 * One isolated run of the base tool over a disposable copy of the unchanged source (DEC-008, strategy B).
 *
 * Each case names the rule set of exactly one run. The two displaced rules run alone, each on its own copy of the same
 * original bytes, so one rule's rewrite never feeds another's. The third case is the internal base component: the
 * unmodified preset without the three rules this kit overrides or replaces. It is not the public base-preset lane: the
 * composed command that wires it to the verdict is a later unit.
 */
enum FixerLane: string
{
    case ClassDefinition = 'class_definition';
    case MethodArgumentSpace = 'method_argument_space';
    case OtherRules = 'other_rules';

    /** The three rules of the preset that the composed command does not run in the base lane (DEC-008). */
    public const array DISPLACED_RULES = ['class_definition', 'method_argument_space', 'no_break_comment'];

    /**
     * Returns the required check this lane implements, or null for the internal base component, whose public check
     * stays open until the composed command exists.
     */
    public function requiredCheck(): ?string
    {
        return match ($this) {
            self::ClassDefinition => RequiredChecks::CLASS_DEFINITION_LANE,
            self::MethodArgumentSpace => RequiredChecks::METHOD_ARGUMENT_SPACE_LANE,
            self::OtherRules => null,
        };
    }
}
