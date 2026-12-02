<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests;

/**
 * Raised by a test whose prerequisite is missing; never counted as a pass.
 */
final class SkippedTest extends \RuntimeException {}
