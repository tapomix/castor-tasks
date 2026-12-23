<?php

namespace Tapomix\Castor\Tests\Unit;

use Castor\Exception\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Tapomix\Castor\Docker\hasBuildableService;
use function Tapomix\Castor\Docker\hasRunningService;
use function Tapomix\Castor\Docker\siteComposeFile;
use function Tapomix\Castor\Docker\validateComposeFile;

class DockerTest extends TestCase
{
    public function testSiteComposeFile(): void
    {
        $this->assertSame('compose.yaml:compose.prod.yaml:compose.app.yaml:compose.override.yaml', siteComposeFile('prod'));
    }

    public function testSiteWithTheExactLinePasses(): void
    {
        validateComposeFile(siteComposeFile('prod'), 'prod', 'prod', true);

        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongSiteLines(): iterable
    {
        yield 'override missing' => ['compose.yaml:compose.prod.yaml:compose.app.yaml', 'prod'];
        yield 'app missing' => ['compose.yaml:compose.prod.yaml:compose.override.yaml', 'prod'];
        yield 'wrong order' => ['compose.yaml:compose.app.yaml:compose.prod.yaml:compose.override.yaml', 'prod'];
        yield 'dev file in prod' => ['compose.yaml:compose.dev.yaml:compose.app.yaml:compose.override.yaml', 'prod'];
        yield 'APP_ENV missing from .env' => ['compose.yaml:compose..yaml:compose.app.yaml:compose.override.yaml', 'prod'];
        yield 'profiles missing' => ['compose.yaml:compose.prod.yaml:compose.app.yaml:compose.override.yaml', ''];
        yield 'profiles of another env' => ['compose.yaml:compose.prod.yaml:compose.app.yaml:compose.override.yaml', 'dev'];
        yield 'nothing set' => ['', ''];
    }

    #[DataProvider('wrongSiteLines')]
    public function testSiteWithAWrongLineIsRefused(string $composeFile, string $profiles): void
    {
        $this->expectException(ProblemException::class);

        validateComposeFile($composeFile, $profiles, 'prod', true);
    }

    public function testRefusalNamesTheExpectedLine(): void
    {
        $this->expectExceptionMessage('compose.yaml:compose.prod.yaml:compose.app.yaml:compose.override.yaml');

        validateComposeFile('compose.yaml', 'prod', 'prod', true);
    }

    public function testRefusalDoesNotBlameTheEnvFileAlone(): void
    {
        // the value may come from an exported variable, which wins over .env
        $this->expectExceptionMessage('environment or .env');

        validateComposeFile('compose.yaml', 'prod', 'prod', true);
    }

    public function testSiteWithoutAppEnvIsRefused(): void
    {
        // with an undefined env the expected line is compose..yaml too: only the explicit check refuses it
        $this->expectExceptionMessage('APP_ENV is not set');

        validateComposeFile('compose.yaml:compose..yaml:compose.app.yaml:compose.override.yaml', '', '', true);
    }

    public function testServiceAcceptsItsOwnList(): void
    {
        // Traefik in dev: no compose.sites.yaml, no profiles
        validateComposeFile('compose.yaml:compose.dev.yaml', '', 'dev', false);

        $this->addToAssertionCount(1);
    }

    public function testServiceWithoutComposeFileIsRefused(): void
    {
        $this->expectException(ProblemException::class);

        validateComposeFile('', '', 'prod', false);
    }

    public function testImageOnlyServiceHasNothingToBuild(): void
    {
        // Traefik: `docker compose build` would warn "No services to build"
        $this->assertFalse(hasBuildableService('{"services":{"traefik":{"image":"traefik:3.7.19"}}}'));
    }

    public function testServiceWithABuildHasSomethingToBuild(): void
    {
        $this->assertTrue(hasBuildableService('{"services":{"pgsql":{"image":"postgres"},"php":{"build":{"context":"."}}}}'));
    }

    public function testUnreadableConfigIsBuilt(): void
    {
        // when in doubt, build: docker compose reports the real problem
        $this->assertTrue(hasBuildableService('not json'));
    }

    public function testListedServiceIsRunning(): void
    {
        $this->assertTrue(hasRunningService("db\nnode\n", 'node'));
    }

    public function testNoServiceIsRunning(): void
    {
        $this->assertFalse(hasRunningService('', 'node'));
    }

    public function testServiceNameIsMatchedWhole(): void
    {
        $this->assertFalse(hasRunningService("node-worker\nmy-node\n", 'node'));
    }

    public function testServiceListWithTtyLineEndings(): void
    {
        $this->assertTrue(hasRunningService("db\r\nnode\r\n", 'node'));
    }
}
