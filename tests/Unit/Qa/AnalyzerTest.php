<?php

namespace Tapomix\Castor\Tests\Unit\Qa;

use PHPUnit\Framework\TestCase;

use function Tapomix\Castor\Qa\Analyzer\buildLintYamlCommand;

class AnalyzerTest extends TestCase
{
    public function testLintYamlChecksTheSchemaWhenAvailable(): void
    {
        $this->assertSame(
            ['php', 'bin/console', 'lint:yaml', '--check-schema', 'config/'],
            buildLintYamlCommand(true),
        );
    }

    public function testLintYamlNeverPassesTheSchemaOptionWithoutValidator(): void
    {
        $cmd = buildLintYamlCommand(false);

        $this->assertSame(['php', 'bin/console', 'lint:yaml', 'config/'], $cmd);
        $this->assertNotContains('--check-schema', $cmd);
    }
}
