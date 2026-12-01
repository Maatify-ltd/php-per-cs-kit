<?php

declare(strict_types=1);

// Compare two composer.lock files: which packages the candidate added, changed or removed, and which of those lie in
// the dependency closure of the given root package (necessary tool-related) or outside it (unrelated).
// Usage: php lock-diff.php <before.lock> <after.lock> <root package name>
[, $beforePath, $afterPath, $root] = $argv;
$load = static function (string $path): array {
    $lock = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $packages = [];
    foreach (array_merge($lock['packages'], $lock['packages-dev']) as $package) {
        $packages[$package['name']] = $package;
    }

    return $packages;
};
$before = $load($beforePath);
$after = $load($afterPath);

$closure = [];
$queue = [$root];
while ($queue !== []) {
    $name = array_pop($queue);
    if (isset($closure[$name]) || !isset($after[$name])) {
        continue;
    }
    $closure[$name] = true;
    foreach (array_keys($after[$name]['require'] ?? []) as $dependency) {
        $queue[] = $dependency;
    }
}

$report = ['added' => [], 'changed' => [], 'removed' => [], 'unchanged' => 0];
foreach ($after as $name => $package) {
    if (!isset($before[$name])) {
        $report['added'][$name] = $package['version'];
    } elseif ($before[$name]['version'] !== $package['version']) {
        $report['changed'][$name] = $before[$name]['version'] . ' -> ' . $package['version'];
    } else {
        ++$report['unchanged'];
    }
}
foreach ($before as $name => $package) {
    if (!isset($after[$name])) {
        $report['removed'][$name] = $package['version'];
    }
}
$touched = array_merge(array_keys($report['added']), array_keys($report['changed']), array_keys($report['removed']));
$report['unrelated_changes'] = array_values(array_filter($touched, static fn (string $n): bool => !isset($closure[$n]) && $n !== $root));
$report['counts'] = ['added' => count($report['added']), 'changed' => count($report['changed']), 'removed' => count($report['removed']), 'unrelated' => count($report['unrelated_changes'])];
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
