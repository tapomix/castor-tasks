<?php

declare(strict_types=1);

namespace Tapomix\Castor\Node;

use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;

use function Castor\variable;
use function Tapomix\Castor\Docker\exec as docker_exec;
use function Tapomix\Castor\Docker\isServiceRunning;
use function Tapomix\Castor\Docker\run as docker_run;

/**
 * In a one-off container when the service is down: a dev server can't start before the first `npm install`.
 *
 * @param string[] $args
 */
#[AsTask(namespace: 'tapomix-node', description: 'Execute Npm command', aliases: ['npm'])]
function npm(
    #[AsRawTokens]
    array $args = [],
): void {
    $service = (string) variable('DOCKER.SERVICES.NODE');
    $command = ['npm', ...$args];

    if (isServiceRunning($service)) {
        docker_exec($service, $command);
    } else {
        docker_run($service, $command);
    }
}
