<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Makes any text safe to print as part of one line of the report.
 *
 * Valid UTF-8 text is kept exactly as it is, except for the characters that end or hide a line: the ASCII control
 * characters and DEL (`\xNN`), the C1 controls such as NEL (`\u{NN}`) and the Unicode line and paragraph separators
 * (`\u{2028}`, `\u{2029}`). Every byte that is not part of a valid UTF-8 sequence is written as `\xNN`. A backslash that
 * would read as the start of one of these escapes (a literal `\x` followed by two upper-case hexadecimal digits, or `\u{`
 * followed by upper-case hexadecimal digits and `}`) is itself written as `\x5C`; every other backslash stays. So two
 * different inputs never give the same result, the result has no line break whatever the input, is always valid UTF-8 and
 * depends only on the input.
 */
final class OneLine
{
    private const string UTF8_UNIT = '[\x20-\x7E]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

    public static function escape(string $text): string
    {
        // A backslash is matched here only when it would read as the start of an escape of this class (see the class comment).
        $pattern = '/(?<escape>\\\\(?=x[0-9A-F]{2}|u\{[0-9A-F]+\}))|(?:' . self::UTF8_UNIT . ')|./s';

        return (string) preg_replace_callback($pattern, static function (array $match): string {
            $unit = $match[0];
            if (strlen($unit) === 2 && $unit[0] === "\xC2" && $unit[1] >= "\x80" && $unit[1] <= "\x9F") {
                return sprintf('\u{%X}', ord($unit[1]));
            }
            if ($unit === "\xE2\x80\xA8") {
                return '\u{2028}';
            }
            if ($unit === "\xE2\x80\xA9") {
                return '\u{2029}';
            }
            if (($match['escape'] ?? '') !== '') {
                return '\x5C';
            }
            if (preg_match('/\A(?:' . self::UTF8_UNIT . ')\z/s', $unit) === 1) {
                return $unit;
            }

            return sprintf('\x%02X', ord($unit[0]));
        }, $text);
    }
}
