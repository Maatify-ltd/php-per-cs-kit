<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Token;

use Maatify\PerCsKit\Report\Diagnostic;

/**
 * Either a parsed source or the diagnostic that explains why it could not be parsed; never both.
 */
final readonly class ParseOutcome
{
    private function __construct(public ?ParsedSource $source, public ?Diagnostic $diagnostic) {}

    /**
     * Wraps a successfully parsed source.
     */
    public static function parsed(ParsedSource $source): self
    {
        return new self($source, null);
    }

    /**
     * Wraps the diagnostic of a source that could not be parsed.
     */
    public static function failed(Diagnostic $diagnostic): self
    {
        return new self(null, $diagnostic);
    }
}
