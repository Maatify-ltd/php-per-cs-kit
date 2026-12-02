<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\Token\ParsedSource;

/**
 * The lines of a parsed source and their layout indentation.
 *
 * The indentation of a line is layout only when the line begins in code. A line that begins inside a multi-line
 * comment, string or heredoc carries bytes of that token, not indentation, so its indentation is reported as unknown.
 */
final readonly class SourceLines
{
    /**
     * @param list<string> $lines Source lines without their `\n`, line one first.
     * @param array<int, true> $inside One-based numbers of the lines that begin inside a multi-line token.
     */
    private function __construct(private array $lines, private array $inside) {}

    /**
     * Builds the line table of a parsed source.
     */
    public static function of(ParsedSource $source): self
    {
        $inside = [];
        $text = '';
        foreach ($source->tokens as $token) {
            $text .= $token->text;
            if (!$token->is([T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML])) {
                continue;
            }
            $breaks = substr_count($token->text, "\n");
            for ($offset = 1; $offset <= $breaks; $offset++) {
                $inside[$token->line + $offset] = true;
            }
        }

        return new self(explode("\n", $text), $inside);
    }

    /**
     * Returns the leading spaces and tabs of a line, or null when the line begins inside a multi-line token or does not exist.
     */
    public function indent(int $line): ?string
    {
        $text = $this->lines[$line - 1] ?? null;
        if ($text === null || isset($this->inside[$line])) {
            return null;
        }

        return preg_match('/\A[ \t]*/', $text, $matches) === 1 ? $matches[0] : '';
    }
}
