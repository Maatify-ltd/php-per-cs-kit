<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Source;

/**
 * One PHP source file captured as exact bytes under a repository-relative path.
 */
final readonly class SourceFile
{
    /**
     * @param string $path Relative path with forward slashes, never absolute and without dot segments.
     * @param string $contents Exact file bytes; no normalisation of line endings or encoding is applied.
     */
    public function __construct(public string $path, public string $contents) {}
}
