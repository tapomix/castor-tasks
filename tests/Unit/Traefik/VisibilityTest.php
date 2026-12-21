<?php

namespace Tapomix\Castor\Tests\Unit\Traefik;

use Castor\Exception\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Tapomix\Castor\Traefik\parseContainerLabels;
use function Tapomix\Castor\Traefik\routerVisibilities;

class VisibilityTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function middlewareLists(): iterable
    {
        yield 'private' => ['visibility-private@file', 'private'];
        yield 'public' => ['visibility-public@file', 'public'];
        yield 'private among others' => ['bank-ratelimit@docker, visibility-private@file', 'private'];
        yield 'deprecated noindex' => ['noindex@file', 'deprecated'];
        yield 'none' => ['bank-ratelimit@docker', 'missing'];
        yield 'empty' => ['', 'missing'];
        yield 'private and public' => ['visibility-private@file,visibility-public@file', 'both'];
        yield 'noindex and private' => ['noindex@file,visibility-private@file', 'both'];
        // without @file, the docker provider is meant: not the shared middleware
        yield 'no provider suffix' => ['visibility-private', 'missing'];
    }

    #[DataProvider('middlewareLists')]
    public function testRouterVisibilityFollowsItsMiddlewares(string $middlewares, string $expected): void
    {
        $labels = [
            'traefik.enable' => 'true',
            'traefik.http.routers.bank-https.entrypoints' => 'websecure',
            'traefik.http.routers.bank-https.middlewares' => $middlewares,
        ];

        self::assertSame(['bank-https' => $expected], routerVisibilities($labels));
    }

    public function testARouterWithoutMiddlewaresLabelIsMissing(): void
    {
        $labels = ['traefik.enable' => 'true', 'traefik.http.routers.blog-https.rule' => 'Host(`blog.example.com`)'];

        // no entrypoints label: the default entrypoints, websecure included
        self::assertSame(['blog-https' => 'missing'], routerVisibilities($labels));
    }

    public function testRoutersOffWebsecureAreIgnored(): void
    {
        $labels = [
            'traefik.enable' => 'true',
            'traefik.http.routers.bank-http.entrypoints' => 'web',
            'traefik.http.routers.bank-https.entrypoints' => 'web,websecure',
            'traefik.http.routers.bank-https.middlewares' => 'visibility-private@file',
        ];

        self::assertSame(['bank-https' => 'private'], routerVisibilities($labels));
    }

    public function testAContainerNotExposedToTraefikHasNoRouter(): void
    {
        $labels = [
            'traefik.enable' => 'false',
            'traefik.http.routers.bank-https.entrypoints' => 'websecure',
        ];

        self::assertSame([], routerVisibilities($labels));
        self::assertSame([], routerVisibilities(['com.docker.compose.project' => 'bank']));
    }

    public function testParseContainerLabelsKeysByNameWithoutTheSlash(): void
    {
        $json = (string) \json_encode([
            ['Name' => '/timing-php', 'Config' => ['Labels' => ['traefik.enable' => 'true']]],
            ['Name' => '/bank-php', 'Config' => ['Labels' => null]],
        ]);

        self::assertSame(['bank-php' => [], 'timing-php' => ['traefik.enable' => 'true']], parseContainerLabels($json));
    }

    public function testParseContainerLabelsRejectsANonArrayOutput(): void
    {
        $this->expectException(ProblemException::class);

        parseContainerLabels('Error: no such object');
    }
}
