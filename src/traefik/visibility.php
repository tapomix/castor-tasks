<?php

declare(strict_types=1);

namespace Tapomix\Castor\Traefik;

use Castor\Attribute\AsTask;
use Castor\Exception\ProblemException;

use function Castor\context;
use function Castor\io;
use function Castor\run;

/* The two shared visibility middlewares (Traefik repository, dynamic/common/_middlewares.yaml): one per router. */
const VISIBILITY_PRIVATE = 'visibility-private@file';
const VISIBILITY_PUBLIC = 'visibility-public@file';

/* The former opt-in of the private sites, kept by Traefik with the content of visibility-private until no router uses it. */
const VISIBILITY_DEPRECATED = 'noindex@file';

/**
 * Report the websecure routers that do not declare exactly one visibility middleware: sites and tools alike.
 *
 * Traefik enforces nothing: a router with neither sends no Referrer-Policy, one with both silently keeps the first.
 * Reads the labels of every container, stopped ones included: a stopped site that restarts after the removal of
 * `noindex` would answer 404. The routers declared by a file are not seen: they live in the Traefik repository.
 *
 * VPS only: locally, the tools behind the loopback-only Traefik (*.docker.lan) have no visibility to declare, the
 * check would only list false positives. TAPOMIX_NAMESPACE_TRAEFIK comes from sites.php, imported with this directory.
 */
#[AsTask(name: 'visibility:check', namespace: TAPOMIX_NAMESPACE_TRAEFIK, description: 'Check that every router declares its visibility middleware (VPS)', aliases: ['traefik:visibility:check'], enabled: EXPR_ENV_PROD)]
function checkVisibility(): int
{
    $rows = [];
    $failures = 0;

    foreach (containerLabels() as $container => $labels) {
        foreach (routerVisibilities($labels) as $router => $verdict) {
            $rows[] = [$container, $router, visibilityLabel($verdict)];
            $failures += 'private' === $verdict || 'public' === $verdict ? 0 : 1;
        }
    }

    if ([] === $rows) {
        io()->note('No container declares a websecure router.');

        return 0;
    }

    io()->table(['Container', 'Router', 'Visibility'], $rows);

    if (0 < $failures) {
        io()->error(\sprintf('%d router(s) without exactly one of %s / %s.', $failures, VISIBILITY_PRIVATE, VISIBILITY_PUBLIC));

        return 1;
    }

    io()->success(\sprintf('Every router declares its visibility, none uses %s.', VISIBILITY_DEPRECATED));

    return 0;
}

/**
 * The labels of every container, stopped ones included.
 *
 * @return array<string, array<string, string>> container name => labels
 */
function containerLabels(): array
{
    $ids = run(['docker', 'ps', '-aq'], context()->withQuiet()->withAllowFailure());
    if (!$ids->isSuccessful()) {
        throw new ProblemException('docker unavailable: ' . (\strtok(\trim($ids->getErrorOutput()), "\n") ?: 'no output'));
    }

    $idList = \preg_split('/\s+/', \trim($ids->getOutput()), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    if ([] === $idList) {
        return [];
    }

    $inspect = run(['docker', 'inspect', ...$idList], context()->withQuiet());

    return parseContainerLabels($inspect->getOutput());
}

/**
 * The output of `docker inspect`, reduced to the labels of each container.
 *
 * @return array<string, array<string, string>> container name => labels
 */
function parseContainerLabels(string $json): array
{
    $containers = \json_decode($json, true);
    if (!\is_array($containers)) {
        throw new ProblemException('Unexpected docker inspect output: not a JSON array.');
    }

    $labels = [];
    foreach ($containers as $container) {
        if (!\is_array($container)) {
            continue;
        }

        $name = \ltrim((string) ($container['Name'] ?? ''), '/');
        $containerLabels = $container['Config']['Labels'] ?? null;
        $labels[$name] = \is_array($containerLabels) ? \array_map(strval(...), $containerLabels) : [];
    }

    \ksort($labels, \SORT_STRING);

    return $labels;
}

/**
 * The visibility of each websecure router declared by these labels: private, public, deprecated, missing or both.
 *
 * A router without an entrypoints label listens on the default entrypoints, websecure included: it is checked too.
 *
 * @param array<string, string> $labels
 *
 * @return array<string, string> router => verdict
 */
function routerVisibilities(array $labels): array
{
    if ('true' !== \strtolower($labels['traefik.enable'] ?? '')) {
        return [];
    }

    $routers = [];
    foreach ($labels as $key => $value) {
        if (1 !== \preg_match('/^traefik\.http\.routers\.([^.]+)\.(\w+)$/i', $key, $matches)) {
            continue;
        }

        $routers[$matches[1]][\strtolower($matches[2])] = $value;
    }

    $verdicts = [];
    foreach ($routers as $router => $settings) {
        if (!listsWebsecure($settings['entrypoints'] ?? null)) {
            continue;
        }

        $verdicts[$router] = visibilityVerdict(splitList($settings['middlewares'] ?? ''));
    }

    \ksort($verdicts, \SORT_STRING);

    return $verdicts;
}

/** @param list<string> $middlewares */
function visibilityVerdict(array $middlewares): string
{
    $private = \in_array(VISIBILITY_PRIVATE, $middlewares, true);
    $public = \in_array(VISIBILITY_PUBLIC, $middlewares, true);
    $deprecated = \in_array(VISIBILITY_DEPRECATED, $middlewares, true);

    if (1 < (int) $private + (int) $public + (int) $deprecated) {
        return 'both';
    }

    return match (true) {
        $private => 'private',
        $public => 'public',
        $deprecated => 'deprecated',
        default => 'missing',
    };
}

function listsWebsecure(?string $entrypoints): bool
{
    return null === $entrypoints || \in_array('websecure', splitList($entrypoints), true);
}

/** @return list<string> */
function splitList(string $list): array
{
    return \array_values(\array_filter(\array_map(trim(...), \explode(',', $list)), static fn (string $item): bool => '' !== $item));
}

function visibilityLabel(string $verdict): string
{
    return match ($verdict) {
        'private' => '<fg=green>✔ private</>',
        'public' => '<fg=green>✔ public</>',
        'deprecated' => \sprintf('<fg=yellow>✘ %s, deprecated: switch to %s</>', VISIBILITY_DEPRECATED, VISIBILITY_PRIVATE),
        'both' => '<fg=red>✘ more than one visibility middleware: the first listed wins</>',
        default => \sprintf('<fg=red>✘ missing: add %s or %s</>', VISIBILITY_PRIVATE, VISIBILITY_PUBLIC),
    };
}
