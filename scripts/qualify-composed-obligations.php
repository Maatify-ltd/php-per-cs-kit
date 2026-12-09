<?php

declare(strict_types=1);

// P5-01: runs obligation cases through the ACTUAL composed command (the installed `per-cs-kit`), one disposable tree per case, and
// judges the complete result, never the exit status alone. Case sources: the Phase 3 specimen sets (`docs/evidence/phase-3/probes`
// and `mixed`: each `<name>.php` with `<name>.expect`, `accept` or `reject`, which hold the false positives and false negatives of
// the three displaced rules in their paired and mixed forms) and scripts/qualify-obligations-cases.php (the supplemental gaps).
// An accepted case must be exit 0, 8 of 8 checks, no finding. A rejected case must be exit 8 with every finding a Violation, one
// of them about the case file (and, where the case names a code, that code), 8 of 8 checks executed: an Error (2), an Unresolved
// result (3) or missing checks are never the proof of a rejection. Output: one row per case and a result line; exit 0 when all hold.
// Usage: php qualify-composed-obligations.php <per-cs-kit launcher> <phase 3 evidence directory> <cases file> <output file>
$arguments = array_slice((array) ($_SERVER['argv'] ?? []), 1);
if (count($arguments) !== 4) {
    fwrite(STDERR, "usage: qualify-composed-obligations.php <launcher> <phase 3 directory> <cases file> <output file>\n");
    exit(2);
}
[$launcher, $phase3, $casesFile, $outputFile] = $arguments;
$cases = [];
foreach (['probes', 'mixed'] as $set) {
    $files = glob($phase3 . '/' . $set . '/*.php');
    sort($files);
    foreach ($files as $path) {
        $expect = trim((string) file_get_contents(substr($path, 0, -4) . '.expect'));
        if (!in_array($expect, ['accept', 'reject'], true)) {
            fwrite(STDERR, "unreadable expectation for $path\n");
            exit(2);
        }
        $cases[] = ['id' => $set . '/' . basename($path, '.php'), 'accept' => $expect === 'accept', 'code' => '', 'source' => (string) file_get_contents($path)];
    }
}
$phase3Count = count($cases);
foreach ((array) require $casesFile as $id => $case) {
    $cases[] = ['id' => 'gap/' . $id, 'accept' => $case[0], 'code' => $case[2], 'source' => $case[3], 'requires' => $case[4] ?? ''];
}
$work = sys_get_temp_dir() . '/per-cs-kit-obligations.' . bin2hex(random_bytes(4));
mkdir($work);
$failures = 0;
$notApplicable = 0;
$rows = [];
foreach ($cases as $case) {
    $tree = $work . '/' . md5($case['id']);
    mkdir($tree . '/src', 0777, true);
    $target = 'src/case.php';
    file_put_contents($tree . '/' . $target, $case['source']);
    $before = md5_file($tree . '/' . $target);
    $process = proc_open([$launcher, 'check', 'src'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tree);
    $output = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $findings = [];
    foreach (explode("\n", $output) as $line) {
        if (preg_match('/^(ERROR|VIOLATION|UNRESOLVED) (\S+) (\S+)/', $line, $found) === 1) {
            $findings[] = $found[1] . ' ' . $found[2] . ' ' . $found[3];
        }
    }
    $problems = [];
    $unparsable = ($case['requires'] ?? '') !== '' && version_compare(PHP_VERSION, $case['requires'], '<');
    if ($unparsable) {
        // Source newer than the running PHP is never Accepted and never a proven Violation: it must be an Error naming the parse
        // failure, with the run marked incomplete. It is not an applicable case on this PHP (no qualification is claimed from it).
        $stated = str_contains($output, 'ERROR PARSE_FAILURE src/case.php') && str_contains($output, 'UNRESOLVED INCOMPLETE_VERIFICATION');
        if ($status !== 2 || !$stated || str_contains($output, 'RESULT ACCEPTED')) {
            $problems[] = 'source newer than the running PHP is not an Error with PARSE_FAILURE and INCOMPLETE_VERIFICATION';
        }
        $failures += $problems === [] ? 0 : 1;
        $rows[] = sprintf('%-62s %-8s exit %d NOT APPLICABLE on PHP %s (requires %s): Error, never Accepted%s', $case['id'], $case['accept'] ? 'accepted' : 'rejected', $status, PHP_VERSION, $case['requires'], $problems === [] ? '' : '  <-- ' . implode('; ', $problems));
        $notApplicable++;
        continue;
    }
    if (!str_contains($output, 'required checks executed: 8 of 8')) {
        $problems[] = 'not all eight checks executed';
    }
    if ($errors !== '') {
        $problems[] = 'standard error is not empty';
    }
    if (md5_file($tree . '/' . $target) !== $before) {
        $problems[] = 'the case file was modified';
    }
    if ($case['accept']) {
        if ($status !== 0 || $findings !== []) {
            $problems[] = 'an accepted case is not exit 0 without a finding';
        }
    } else {
        $about = array_filter($findings, static fn(string $finding): bool => str_starts_with($finding, 'VIOLATION ') && str_ends_with(explode(':', $finding)[0], $target)
            && ($case['code'] === '' || str_contains($finding, ' ' . $case['code'] . ' ')));
        $others = array_filter($findings, static fn(string $finding): bool => !str_starts_with($finding, 'VIOLATION '));
        if ($status !== 8 || $about === [] || $others !== []) {
            $problems[] = 'a rejected case is not exit 8 with the expected Violation and no Error or Unresolved finding';
        }
    }
    $failures += $problems === [] ? 0 : 1;
    $rows[] = sprintf('%-62s %-8s exit %d [%s]%s', $case['id'], $case['accept'] ? 'accepted' : 'rejected', $status, implode('; ', $findings), $problems === [] ? '' : '  <-- ' . implode('; ', $problems));
}
exec('rm -rf ' . escapeshellarg($work));
$summary = sprintf('obligation cases through the composed command: %d (phase 3 specimens %d, supplemental gaps %d; not applicable on this PHP %d); failures %d', count($cases), $phase3Count, count($cases) - $phase3Count, $notApplicable, $failures);
file_put_contents($outputFile, implode("\n", $rows) . "\n" . $summary . "\n");
echo implode("\n", $rows), "\n", $summary, "\n";
exit($failures === 0 ? 0 : 1);
