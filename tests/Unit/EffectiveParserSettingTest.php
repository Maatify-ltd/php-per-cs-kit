<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Tests\TestCase;

/**
 * The parser of the command, the real `php -l` and the base tool judge the bytes under one effective `short_open_tag`: the
 * setting of the PHP that runs the command. Each case runs a fresh PHP with the setting given on its command line (it cannot be
 * changed at run time), tokenizes the source there, validates it through the real lint and starts a fake tool that reports
 * the setting it was started with.
 */
final class EffectiveParserSettingTest extends TestCase
{
    /**
     * @return array{string, string, string, string} Whether the parent tokenizes an opening tag (`opens` or `text`), the lint finding code (or `none`), `completed` or `incomplete`, and the setting the tool saw (`true`, `false` or `unknown`).
     */
    private function probe(string $setting, string $source): array
    {
        $bootstrap = var_export(dirname(__DIR__) . '/bootstrap.php', true);
        $tool = $this->temporaryDirectory() . '/tool.php';
        file_put_contents($tool, "<?php\nfwrite(STDERR, 'short_open_tag=' . var_export((bool) ini_get('short_open_tag'), true)); exit(1);");
        $code = <<<PHP
            require {$bootstrap};
            \$source = new Maatify\\PerCsKit\\Source\\SourceFile('a.php', unserialize(\$argv[1]));
            \$opens = false;
            foreach (\\PhpToken::tokenize(\$source->contents) as \$token) {
                \$opens = \$opens || \$token->id === T_OPEN_TAG;
            }
            \$syntax = (new Maatify\\PerCsKit\\Cli\\PhpSyntaxValidator())->validate([\$source]);
            \$notes = [];
            (new Maatify\\PerCsKit\\StrategyB\\ProcessFixerRunner(\$argv[2], 5, null, PHP_BINARY, static function (string \$note) use (&\$notes): void { \$notes[] = \$note; }))
                ->run(Maatify\\PerCsKit\\StrategyB\\FixerLane::ClassDefinition, [\$source]);
            echo json_encode([\$opens, \$syntax->diagnostics === [] ? 'none' : \$syntax->diagnostics[0]->code, \$syntax->completed, \$notes[0] ?? '']);
            PHP;
        $outFile = $this->temporaryDirectory() . '/probe.out';
        $errFile = $this->temporaryDirectory() . '/probe.err';
        $process = proc_open([PHP_BINARY, '-d', 'short_open_tag=' . $setting, '-r', $code, serialize($source), $tool], [1 => ['file', $outFile, 'w'], 2 => ['file', $errFile, 'w']], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('the probe PHP could not be started');
        }
        proc_close($process);
        $out = (string) file_get_contents($outFile);
        $err = (string) file_get_contents($errFile);
        $decoded = json_decode($out, true);
        if (!is_array($decoded) || !isset($decoded[0], $decoded[1], $decoded[2], $decoded[3]) || !is_bool($decoded[0]) || !is_string($decoded[1]) || !is_bool($decoded[2]) || !is_string($decoded[3])) {
            throw new \RuntimeException('unexpected probe output: ' . $out . $err);
        }
        [$opens, $code, $completed, $note] = [$decoded[0], $decoded[1], $decoded[2], $decoded[3]];
        $seen = preg_match('/short_open_tag=(true|false)/', $note, $found) === 1 ? $found[1] : 'unknown';

        return [$opens ? 'opens' : 'text', $code, $completed ? 'completed' : 'incomplete', $seen];
    }

    public function testAShortTagIsJudgedUnderTheSettingOfTheRunningPhp(): void
    {
        $this->assertSame(['opens', 'PHP_SYNTAX_INVALID', 'completed', 'true'], $this->probe('1', '<? break; ?>'), 'enabled: parsed, rejected by the lint and seen by the tool as enabled');
        $this->assertSame(['text', 'none', 'completed', 'false'], $this->probe('0', '<? break; ?>'), 'disabled: inline text for all three');
    }

    public function testALongTagIsJudgedTheSameUnderEitherSetting(): void
    {
        foreach ([['1', 'true'], ['0', 'false']] as [$setting, $seen]) {
            $this->assertSame(['opens', 'PHP_SYNTAX_INVALID', 'completed', $seen], $this->probe($setting, "<?php break; ?>\n"), 'invalid with ' . $setting);
            $this->assertSame(['opens', 'none', 'completed', $seen], $this->probe($setting, "<?php\n\ndeclare(strict_types=1);\n"), 'valid with ' . $setting);
        }
    }
}
