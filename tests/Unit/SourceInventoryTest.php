<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceInventory;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Traversal controls: deterministic order, exact bytes, refusals instead of silent skips, and no mutation.
 */
final class SourceInventoryTest extends TestCase
{
    public function testFilesAreCapturedInBytewiseOrderWithExactBytes(): void
    {
        $root = $this->temporaryDirectory();
        mkdir("$root/sub/deeper", 0777, true);
        file_put_contents("$root/beta.php", "<?php\r\n// crlf\r\n");
        file_put_contents("$root/Zeta.php", '<?php // upper-case name sorts before lower-case bytewise');
        file_put_contents("$root/sub/deeper/z.php", '<?php // z');
        file_put_contents("$root/sub/a.php", '<?php // a');
        file_put_contents("$root/readme.txt", 'ignored');
        file_put_contents("$root/upper.PHP", '<?php // suffix compared without regard to case');

        $result = SourceInventory::collect($root);
        $this->assertTrue($result->isComplete());
        $this->assertSame(['Zeta.php', 'beta.php', 'sub/a.php', 'sub/deeper/z.php', 'upper.PHP'], array_map(static fn($f) => $f->path, $result->files));
        $this->assertSame("<?php\r\n// crlf\r\n", $result->files[1]->contents);
        $this->assertSame(['readme.txt'], $result->ignored);
    }

    public function testRepeatedRunsAreIdenticalAndTheTreeIsNotModified(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a.php", '<?php // a');
        file_put_contents("$root/b.php", '<?php // b');
        $before = $this->fingerprint($root);

        $first = SourceInventory::collect($root);
        $second = SourceInventory::collect($root);

        $this->assertSame(serialize($first), serialize($second));
        $this->assertSame($before, $this->fingerprint($root));
    }

    public function testSymbolicLinksAreRefusedNotFollowed(): void
    {
        $root = $this->temporaryDirectory();
        $outside = $this->temporaryDirectory();
        file_put_contents("$outside/secret.php", '<?php // outside');
        symlink("$outside/secret.php", "$root/link.php");
        symlink($outside, "$root/dirlink");
        symlink("$root/missing", "$root/dangling.php");
        file_put_contents("$root/real.php", '<?php // real');

        $result = SourceInventory::collect($root);
        $this->assertSame(['real.php'], array_map(static fn($f) => $f->path, $result->files));
        $this->assertSame(['SYMLINK_REFUSED', 'SYMLINK_REFUSED', 'SYMLINK_REFUSED'], array_map(static fn($d) => $d->code, $result->diagnostics));
        $this->assertTrue(!$result->isComplete());
    }

    public function testSymbolicLinkRootIsRefused(): void
    {
        $real = $this->temporaryDirectory();
        $link = $this->temporaryDirectory() . '/root-link';
        symlink($real, $link);
        $this->assertSame('ROOT_SYMLINK', SourceInventory::collect($link)->diagnostics[0]->code);
    }

    public function testMissingOrNonDirectoryRootIsRefused(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/file.php", '<?php');
        $this->assertSame('ROOT_NOT_DIRECTORY', SourceInventory::collect("$root/missing")->diagnostics[0]->code);
        $this->assertSame('ROOT_NOT_DIRECTORY', SourceInventory::collect("$root/file.php")->diagnostics[0]->code);
    }

    public function testSpecialFileIsRefused(): void
    {
        if (!function_exists('posix_mkfifo')) {
            $this->markSkipped('posix_mkfifo is not available');
        }
        $root = $this->temporaryDirectory();
        posix_mkfifo("$root/pipe.php", 0600);
        $result = SourceInventory::collect($root);
        $this->assertSame(['SPECIAL_FILE_REFUSED'], array_map(static fn($d) => $d->code, $result->diagnostics));
    }

    public function testNulByteFileIsRefused(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/nul.php", "<?php // a\0b");
        $result = SourceInventory::collect($root);
        $this->assertSame([], $result->files);
        $this->assertSame('NUL_BYTE_REFUSED', $result->diagnostics[0]->code);
    }

    public function testControlCharacterInNameIsRefusedAndKeptRawForTheSingleEscapeOfTheReport(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a\nb.php", '<?php');
        file_put_contents("$root/c\td.txt", 'not php, still refused');
        $result = SourceInventory::collect($root);
        $this->assertSame(['ENTRY_NAME_REFUSED', 'ENTRY_NAME_REFUSED'], array_map(static fn($d) => $d->code, $result->diagnostics));
        $this->assertSame("a\nb.php", $result->diagnostics[0]->path);
    }

    public function testOversizedFileIsRefused(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/big.php", '<?php // ' . str_repeat('x', 100));
        file_put_contents("$root/ok.php", '<?php');
        $result = SourceInventory::collect($root, 50);
        $this->assertSame(['ok.php'], array_map(static fn($f) => $f->path, $result->files));
        $this->assertSame('FILE_TOO_LARGE', $result->diagnostics[0]->code);
    }

    public function testUnlistableDirectoryIsRefusedNotSkipped(): void
    {
        $this->requireNonRoot();
        $root = $this->temporaryDirectory();
        mkdir("$root/locked");
        file_put_contents("$root/locked/hidden.php", '<?php');
        chmod("$root/locked", 0000);
        try {
            $result = SourceInventory::collect($root);
        } finally {
            chmod("$root/locked", 0700);
        }
        $this->assertSame('UNREADABLE_DIRECTORY', $result->diagnostics[0]->code);
        $this->assertSame('locked', $result->diagnostics[0]->path);
    }

    public function testDirectoryNamedLikeAPhpFileIsTraversed(): void
    {
        $root = $this->temporaryDirectory();
        mkdir("$root/odd.php");
        file_put_contents("$root/odd.php/inner.php", '<?php');
        $result = SourceInventory::collect($root);
        $this->assertSame(['odd.php/inner.php'], array_map(static fn($f) => $f->path, $result->files));
    }

    public function testRootAliasesOfASymbolicLinkAreRefused(): void
    {
        $base = $this->temporaryDirectory();
        mkdir("$base/real");
        file_put_contents("$base/real/a.php", '<?php // target');
        symlink("$base/real", "$base/link");
        foreach (['link', 'link/', 'link//', 'link/.', 'link/./', './link/', 'link/./.'] as $alias) {
            $result = SourceInventory::collect("$base/$alias");
            $this->assertSame([], $result->files, "alias $alias must not enter the link target");
            $this->assertSame('ROOT_SYMLINK', $result->diagnostics[0]->code, "alias $alias");
        }
    }

    public function testUnsupportedRootFormsAreRefused(): void
    {
        $base = $this->temporaryDirectory();
        mkdir("$base/real");
        foreach (['', "$base/real/../real", 'phar://x.phar', 'file://' . $base, "$base/re\0al"] as $root) {
            $result = SourceInventory::collect($root);
            $this->assertSame([], $result->files);
            $this->assertSame('ROOT_PATH_REFUSED', $result->diagnostics[0]->code, 'root ' . json_encode($root));
        }
    }

    public function testGlobalBytewiseOrderNotDepthFirstNameOrder(): void
    {
        // Bytewise, "a.php" < "a/a.php" because "." (0x2E) sorts before "/" (0x2F). Depth-first name order visits "a" first.
        $root = $this->temporaryDirectory();
        mkdir("$root/a");
        file_put_contents("$root/a.php", '<?php // top');
        file_put_contents("$root/a/a.php", '<?php // nested');
        file_put_contents("$root/a-b.php", '<?php // dash');
        $paths = array_map(static fn($f) => $f->path, SourceInventory::collect($root)->files);
        $this->assertSame(['a-b.php', 'a.php', 'a/a.php'], $paths);
    }

    public function testEmptyInventoryIsNeverACleanPass(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/readme.txt", 'not php');
        $result = SourceInventory::collect($root);
        $this->assertSame([], $result->files);
        $this->assertSame('EMPTY_INVENTORY', $result->diagnostics[0]->code);
        $this->assertSame(Outcome::Unresolved, $result->diagnostics[0]->outcome);
        $this->assertTrue(!$result->isComplete());
    }

    public function testNonPhpFilesAreListedAsIgnoredNotSilentlyDropped(): void
    {
        $root = $this->temporaryDirectory();
        mkdir("$root/sub");
        file_put_contents("$root/a.php", '<?php');
        file_put_contents("$root/sub/notes.txt", 'x');
        file_put_contents("$root/sub/page.phtml", '<?php');
        $result = SourceInventory::collect($root);
        $this->assertSame(['sub/notes.txt', 'sub/page.phtml'], $result->ignored);
    }

    public function testAFileThatIsIdentifiablePhpButNotSelectedByNameIsListedForTheCaller(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a.php", '<?php');
        file_put_contents("$root/console", "#!/usr/bin/env php\n<?php\n\nbreak;\n");
        file_put_contents("$root/direct", "#!/usr/bin/php\n<?php\n");
        file_put_contents("$root/versioned", "#!/usr/local/bin/php8.4 -d display_errors=1\n<?php\n");
        file_put_contents("$root/env-flags", "#!/usr/bin/env -S php -d memory_limit=-1\n<?php\n");
        file_put_contents("$root/bare", "<?php\n\n\$x = 1;\n");
        file_put_contents("$root/bom", "\xEF\xBB\xBF<?php\n");
        file_put_contents("$root/leading", "\n \t<?php\n");
        file_put_contents("$root/short-echo", "<?= 1 ?>\n");
        file_put_contents("$root/upper-tag", "<?PHP\necho 1;\n");
        file_put_contents("$root/shebang-only", "#!/usr/bin/env php\n");
        file_put_contents("$root/page.phtml", '<?php echo 1;');
        $result = SourceInventory::collect($root);
        $this->assertSame(['bare', 'bom', 'console', 'direct', 'env-flags', 'leading', 'page.phtml', 'shebang-only', 'short-echo', 'upper-tag', 'versioned'], $result->unselectedPhp);
        $this->assertSame(['bare', 'bom', 'console', 'direct', 'env-flags', 'leading', 'page.phtml', 'shebang-only', 'short-echo', 'upper-tag', 'versioned'], $result->ignored);
        $this->assertSame(['a.php'], array_map(static fn($f) => $f->path, $result->files));
    }

    public function testOrdinaryFilesAndProseThatMentionPhpAreNotIdentifiedAsPhp(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a.php", '<?php');
        file_put_contents("$root/launcher", "#!/bin/sh\nexec php bin/tool.php \"\$@\"\n");
        file_put_contents("$root/python", "#!/usr/bin/env python3\nprint('<?php')\n");
        file_put_contents("$root/phpunit-runner", "#!/bin/sh\n# php is used below\n");
        file_put_contents("$root/notes.md", "# Title\n\n```php\n<?php\necho 1;\n```\n");
        file_put_contents("$root/config.json", '{"php": "<?php"}');
        file_put_contents("$root/page.html", "<html><body><p>Use &lt;?php to open a block.</p></body></html>\n");
        file_put_contents("$root/notes.htm", "<pre>&lt;?php echo 1;</pre>\n");
        file_put_contents("$root/script.sh", "#!/bin/sh\nprintf '<?php\\necho 1;\\n' > out.txt\n");
        file_put_contents("$root/xml", "<?xml version=\"1.0\"?>\n<a/>\n");
        file_put_contents("$root/empty", '');
        file_put_contents("$root/phpish", "#!/usr/bin/env phpsh\n");
        file_put_contents("$root/prefixed", "<?phpx\n");
        $result = SourceInventory::collect($root);
        $this->assertSame([], $result->unselectedPhp);
        $this->assertSame(['config.json', 'empty', 'launcher', 'notes.htm', 'notes.md', 'page.html', 'phpish', 'phpunit-runner', 'prefixed', 'python', 'script.sh', 'xml'], $result->ignored);
    }

    public function testAMarkupTemplateWithARealPhpBlockIsIdentifiedAsMixedPhp(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a.php", '<?php');
        file_put_contents("$root/page.html", "<html>\n<?php break; ?>\n</html>\n");
        file_put_contents("$root/UPPER.HTM", "<p><?= \$x ?></p>\n");
        file_put_contents("$root/view.xhtml", "<div><?php echo 1;\n");
        file_put_contents("$root/notes.md", "# Notes\n\n```php\n<?php\necho 1;\n```\n");
        file_put_contents("$root/plain.html", "<html><body>no code</body></html>\n");
        file_put_contents("$root/data.txt", "x <?php y\n");
        $result = SourceInventory::collect($root);
        $this->assertSame(['UPPER.HTM', 'page.html', 'view.xhtml'], $result->unselectedPhp);
        $this->assertSame(['UPPER.HTM', 'data.txt', 'notes.md', 'page.html', 'plain.html', 'view.xhtml'], $result->ignored);
        $this->assertTrue(SourceInventory::isUnselectedPhp('x.html', "<p><?php echo 1; ?></p>"));
        $this->assertTrue(SourceInventory::isUnselectedPhp('console', "#!/usr/bin/env php\n"));
        $this->assertTrue(!SourceInventory::isUnselectedPhp('x.md', "<p><?php echo 1; ?></p>"), 'only the markup suffixes make a real PHP block mean maintained mixed source');
        $this->assertTrue(!SourceInventory::isUnselectedPhp('x.html', '<p>&lt;?php</p>'));
    }

    public function testTheNameAndContentPredicatesAreTheOnesTheInventoryUses(): void
    {
        $this->assertTrue(SourceInventory::isSelectedName('a.php'));
        $this->assertTrue(SourceInventory::isSelectedName('dir/B.PHP'));
        $this->assertTrue(!SourceInventory::isSelectedName('a.php.txt'));
        $this->assertTrue(!SourceInventory::isSelectedName('php'));
        $this->assertTrue(SourceInventory::identifiesPhp("#!/usr/bin/env php\n"));
        $this->assertTrue(SourceInventory::identifiesPhp("<?php\n"));
        $this->assertTrue(!SourceInventory::identifiesPhp("hello <?php\n"));
        $this->assertTrue(!SourceInventory::identifiesPhp(''));
    }

    public function testSuffixSelectionIsCaseInsensitive(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/Upper.PHP", '<?php // upper');
        file_put_contents("$root/mixed.PhP", '<?php // mixed');
        $result = SourceInventory::collect($root);
        $this->assertSame(['Upper.PHP', 'mixed.PhP'], array_map(static fn($f) => $f->path, $result->files));
        $this->assertSame([], $result->ignored);
    }

    public function testUnreadableFileIsRefusedNotSkipped(): void
    {
        $this->requireNonRoot();
        $root = $this->temporaryDirectory();
        file_put_contents("$root/locked.php", '<?php');
        chmod("$root/locked.php", 0000);
        try {
            $result = SourceInventory::collect($root);
        } finally {
            chmod("$root/locked.php", 0600);
        }
        $this->assertSame('UNREADABLE_FILE', $result->diagnostics[0]->code);
        $this->assertSame('locked.php', $result->diagnostics[0]->path);
    }

    public function testNonPhpRegularFilesFollowTheSameRefusalContractWithoutBeingTreatedAsPhp(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/ok.php", '<?php // fine');
        file_put_contents("$root/data.bin", "binary\0data");
        file_put_contents("$root/notes.txt", str_repeat('x', 100));
        file_put_contents("$root/plain.txt", 'ordinary text is data, not PHP');
        $result = SourceInventory::collect($root, 50);
        $codes = [];
        foreach ($result->diagnostics as $diagnostic) {
            $codes[$diagnostic->path] = $diagnostic->code;
        }
        $this->assertSame(['data.bin' => 'NUL_BYTE_REFUSED', 'notes.txt' => 'FILE_TOO_LARGE'], $codes);
        $this->assertSame(['ok.php'], array_map(static fn($f) => $f->path, $result->files));
        $this->assertSame(['plain.txt'], $result->ignored);
        $this->assertTrue(!$result->isComplete());
    }

    public function testUnreadableNonPhpFileIsRefused(): void
    {
        $this->requireNonRoot();
        $root = $this->temporaryDirectory();
        file_put_contents("$root/ok.php", '<?php');
        file_put_contents("$root/secret.txt", 'x');
        chmod("$root/secret.txt", 0000);
        try {
            $result = SourceInventory::collect($root);
        } finally {
            chmod("$root/secret.txt", 0600);
        }
        $this->assertSame('UNREADABLE_FILE', $result->diagnostics[0]->code);
        $this->assertSame('secret.txt', $result->diagnostics[0]->path);
    }

    public function testNonPhpFileDataIsNeverCapturedAsSource(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a.php", '<?php');
        file_put_contents("$root/b.txt", 'not php');
        $result = SourceInventory::collect($root);
        $this->assertTrue($result->isComplete());
        $this->assertSame(['a.php'], array_map(static fn($f) => $f->path, $result->files));
    }

    public function testExcessiveDepthIsRefused(): void
    {
        $root = $this->temporaryDirectory();
        $path = $root;
        for ($level = 0; $level <= SourceInventory::MAX_DEPTH + 1; $level++) {
            $path .= '/d';
        }
        mkdir($path, 0777, true);
        file_put_contents("$path/deep.php", '<?php');
        $result = SourceInventory::collect($root);
        $this->assertTrue(in_array('DEPTH_EXCEEDED', array_map(static fn($d) => $d->code, $result->diagnostics), true));
        $this->assertSame([], $result->files);
    }

    /**
     * Fingerprints a tree by relative path, type, permissions and content hash.
     */
    private function fingerprint(string $root): string
    {
        $entries = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            $entries[] = $item->getPathname() . ':' . $item->getType() . ':' . decoct($item->getPerms()) . ':' . ($item->isFile() ? (string) sha1_file($item->getPathname()) : '');
        }
        sort($entries);

        return implode("\n", $entries);
    }
}
