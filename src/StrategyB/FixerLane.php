<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Report\RequiredChecks;

/**
 * One isolated run of the base tool over a disposable copy of the unchanged source (DEC-009, strategy B).
 *
 * Each case names the rule set of exactly one run. The two displaced rules run alone, each on its own copy of the same
 * original bytes, so one rule's rewrite never feeds another's. The third case is the internal base component: the
 * unmodified preset without the three rules this kit overrides or replaces. It is an internal component with no required
 * check of its own: the composed command counts it as the public `base-preset-lane` (`RequiredChecks::BASE_PRESET_LANE`).
 */
enum FixerLane: string
{
    case ClassDefinition = 'class_definition';
    case MethodArgumentSpace = 'method_argument_space';
    case OtherRules = 'other_rules';

    /** The three rules of the preset that the composed command does not run in the base lane (DEC-009). */
    public const array DISPLACED_RULES = ['class_definition', 'method_argument_space', 'no_break_comment'];

    /**
     * Returns the required check this lane implements, or null for the internal base component: the composed boundary
     * counts the public `base-preset-lane` itself when that component completes.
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
