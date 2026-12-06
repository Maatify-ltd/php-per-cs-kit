<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Token;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;

/**
 * Parses sources into PhpToken streams with the running PHP parser.
 *
 * Parsing uses TOKEN_PARSE, so the engine's grammar decides what is valid. A source that this PHP version cannot
 * parse, whether it is invalid or uses syntax newer than the running version, is never accepted and never guessed:
 * it yields an Error diagnostic that names the running version, so a host older than the source syntax fails
 * explicitly instead of passing in silence.
 *
 * Limit: TOKEN_PARSE is the engine's grammar parse, not a compilation. It accepts some sources that fail to
 * compile (`break;` outside a loop, a duplicate parameter name), so a successful parse is not proof that the source
 * is valid PHP. The composed boundary must add real syntax validation (required check `php-syntax-validation`).
 */
final class SourceTokenizer
{
    /**
     * Parses one source file.
     *
     * @return ParseOutcome The token stream, or an Error diagnostic `PARSE_FAILURE` at the parser's reported line.
     */
    public static function parse(SourceFile $file): ParseOutcome
    {
        return self::parseContents($file->path, $file->contents);
    }

    /**
     * Parses source bytes that are identified only by a path, for example the output of a rewriting tool.
     *
     * @param string $path Path used in diagnostics.
     * @param string $contents Exact source bytes.
     */
    public static function parseContents(string $path, string $contents): ParseOutcome
    {
        try {
            $tokens = \PhpToken::tokenize($contents, TOKEN_PARSE);
        } catch (\ParseError $error) {
            return ParseOutcome::failed(new Diagnostic(
                Outcome::Error,
                'PARSE_FAILURE',
                $path,
                max(0, $error->getLine()),
                sprintf(
                    'PHP %s cannot parse this source (invalid syntax or syntax newer than this PHP version): %s.',
                    PHP_VERSION,
                    $error->getMessage(),
                ),
            ));
        }

        $list = [];
        foreach ($tokens as $token) {
            $list[] = $token;
        }

        return ParseOutcome::parsed(new ParsedSource($path, $list));
    }
}
