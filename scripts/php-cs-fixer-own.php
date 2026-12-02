<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

// Configuration of the base-tool check that scripts/verify-own-php-style.sh runs over this repository's own PHP.
// It selects exactly the upstream @PER-CS3x0 preset and nothing else: no override, no extra rule, no risky rule.
// A clean run of this raw preset is NOT a demonstration of PER-CS 3.1 compliance (see the obligation ledger).
// Paths: src/, tests/ and the PHP files in scripts/ (this file included).
$root = getenv('PER_CS_KIT_ROOT');
if ($root === false || !is_dir($root)) {
    throw new RuntimeException('PER_CS_KIT_ROOT must name the repository root.');
}

return (new Config())
    ->setRules(['@PER-CS3x0' => true])
    ->setRiskyAllowed(false)
    ->setUsingCache(false)
    ->setFinder(Finder::create()->in([$root . '/src', $root . '/tests', $root . '/scripts'])->name('/\\.php$/i'));
