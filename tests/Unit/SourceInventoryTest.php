<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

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
        file_put_contents("$root/upper.PHP", 'ignored: only the lower-case suffix is in scope');

        $result = SourceInventory::collect($root);
        $this->assertTrue($result->isComplete());
        $this->assertSame(['Zeta.php', 'beta.php', 'sub/a.php', 'sub/deeper/z.php'], array_map(static fn($f) => $f->path, $result->files));
        $this->assertSame("<?php\r\n// crlf\r\n", $result->files[1]->contents);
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
            return;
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

    public function testControlCharacterInNameIsRefusedAndEscapedInTheReport(): void
    {
        $root = $this->temporaryDirectory();
        file_put_contents("$root/a\nb.php", '<?php');
        file_put_contents("$root/c\td.txt", 'not php, still refused');
        $result = SourceInventory::collect($root);
        $this->assertSame(['ENTRY_NAME_REFUSED', 'ENTRY_NAME_REFUSED'], array_map(static fn($d) => $d->code, $result->diagnostics));
        $this->assertSame('a\\x0Ab.php', $result->diagnostics[0]->path);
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
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            return;
        }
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

    /**
     * Fingerprints a tree by relative path, type, permissions and content hash.
     */
    private function fingerprint(string $root): string
    {
        $entries = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            $entries[] = $item->getPathname() . ':' . $item->getType() . ':' . decoct($item->getPerms()) . ':' . ($item->isFile() ? sha1_file($item->getPathname()) : '');
        }
        sort($entries);

        return implode("\n", $entries);
    }
}
