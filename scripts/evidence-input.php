<?php

declare(strict_types=1);

// Shared input checks of the evidence utilities: a JSON object is read with the keys exactly as written, so that a key given
// twice, which the decoder silently collapses, is seen. Nothing here is an approval mechanism.

/**
 * Returns the keys of the top-level object of a JSON text exactly as written, in order, so that a key given twice is seen: the
 * decoder keeps only the last one, and counting the decoded cases cannot reveal it. Returns null when the text is not an object
 * whose keys can be read.
 *
 * @return list<string>|null
 */
function topLevelKeys(string $json): ?array
{
    $keys = [];
    $depth = 0;
    $expectKey = false;
    $length = strlen($json);
    for ($i = 0; $i < $length; $i++) {
        $char = $json[$i];
        if ($char === '"') {
            $end = $i + 1;
            while ($end < $length && $json[$end] !== '"') {
                $end += $json[$end] === '\\' ? 2 : 1;
            }
            if ($end >= $length) {
                return null;
            }
            if ($depth === 1 && $expectKey) {
                $key = json_decode(substr($json, $i, $end - $i + 1));
                if (!is_string($key)) {
                    return null;
                }
                $keys[] = $key;
                $expectKey = false;
            }
            $i = $end;
        } elseif ($char === '{' || $char === '[') {
            $depth++;
            $expectKey = $depth === 1 && $char === '{';
        } elseif ($char === '}' || $char === ']') {
            $depth--;
        } elseif ($char === ',' && $depth === 1) {
            $expectKey = true;
        }
    }

    return $depth === 0 ? $keys : null;
}

/**
 * Tells whether a name cannot be written safely to a row of a result file: empty, or holding a control character.
 */
function isUnsafeName(string $name): bool
{
    return $name === '' || preg_match('/[\x00-\x1f\x7f]/', $name) === 1;
}
