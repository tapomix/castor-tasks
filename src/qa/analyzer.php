<?php

declare(strict_types=1);

namespace Tapomix\Castor\Qa\Analyzer;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\fs;
use function Castor\io;
use function Castor\variable;
use function Tapomix\Castor\Docker\exec as docker_exec;
use function Tapomix\Castor\Qa\buildLocalPath;

/** @param string[] $cmd */
function analyze(array $cmd): int
{
    // Castor ignores a returned Process: only an int becomes the exit code
    return docker_exec((string) variable('DOCKER.SERVICES.PHP'), $cmd, context()->withAllowFailure())->getExitCode() ?? 0;
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Lint Twig templates', aliases: ['lint-twig'], enabled: EXPR_FRAMEWORK_SYMFONY . ' && ' . EXPR_ENV_DEV)]
function lintTwig(): int
{
    if (!fs()->exists(buildLocalPath('vendor/symfony/twig-bundle'))) {
        io()->warning('Twig bundle not found');

        return 0;
    }

    io()->title('Running Twig Linter');

    return analyze(['php', 'bin/console', 'lint:twig', '--show-deprecations', 'templates/']);
}

/** @return string[] */
function buildLintYamlCommand(bool $checkSchema): array
{
    // without opis/json-schema, --check-schema makes the command fail instead of skipping the schema
    return ['php', 'bin/console', 'lint:yaml', ...($checkSchema ? ['--check-schema'] : []), 'config/'];
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Lint YAML config files', aliases: ['lint-yaml'], enabled: EXPR_FRAMEWORK_SYMFONY . ' && ' . EXPR_ENV_DEV)]
function lintYaml(): int
{
    if (!fs()->exists(buildLocalPath('vendor/symfony/yaml'))) {
        io()->warning('Symfony YAML component not found');

        return 0;
    }

    $checkSchema = fs()->exists(buildLocalPath('vendor/opis/json-schema'));
    if (!$checkSchema) {
        io()->warning('Schema validation skipped (syntax only): require opis/json-schema as a dev dependency to enable it');
    }

    io()->title('Running YAML Linter' . ($checkSchema ? '' : ' (syntax only)'));

    return analyze(buildLintYamlCommand($checkSchema));
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Run PHP-CS-Fixer', aliases: ['php-cs', 'cs'], enabled: EXPR_ENV_DEV)]
function phpCsFixer(
    #[AsOption(shortcut: 'f', description: 'Really fix issues')]
    bool $fix = false,
): int {
    $binary = 'vendor/bin/php-cs-fixer';

    if (!fs()->exists(buildLocalPath($binary))) {
        io()->warning('Binary php-cs-fixer not found');

        return 0;
    }

    $cmd = [$binary, 'fix'];
    if (!$fix) {
        $cmd = [...$cmd, '--dry-run', '-vv', '--diff', '--show-progress=dots'];
    }

    io()->title('Running PHP-CS-Fixer' . ($fix ? '' : ' (**dry-run**)'));

    return analyze($cmd);
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Run PHPStan', aliases: ['phpstan'], enabled: EXPR_ENV_DEV)]
function phpstan(): int
{
    $binary = 'vendor/bin/phpstan';

    if (!fs()->exists(buildLocalPath($binary))) {
        io()->warning('Binary phpstan not found');

        return 0;
    }

    io()->title('Running PHPStan (**dry-run**)');

    return analyze([$binary, 'analyse', '--memory-limit', '256M']);
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Run Pint', aliases: ['pint'], enabled: EXPR_FRAMEWORK_LARAVEL . ' && ' . EXPR_ENV_DEV)]
function pint(
    #[AsOption(shortcut: 'f', description: 'Really fix issues')]
    bool $fix = false,
): int {
    $binary = 'vendor/bin/pint';

    if (!fs()->exists(buildLocalPath($binary))) {
        io()->warning('Binary pint not found');

        return 0;
    }

    $cmd = [$binary, 'app/'];
    if (!$fix) {
        $cmd = [...$cmd, '--test', '-v'];
    }

    io()->title('Running Pint' . ($fix ? '' : ' (**dry-run**)'));

    return analyze($cmd);
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Run Rector', aliases: ['rector'], enabled: EXPR_ENV_DEV)]
function rector(
    #[AsOption(shortcut: 'f', description: 'Really fix issues')]
    bool $fix = false,
): int {
    $binary = 'vendor/bin/rector';

    if (!fs()->exists(buildLocalPath($binary))) {
        io()->warning('Binary rector not found');

        return 0;
    }

    $cmd = [$binary, 'process'];
    if (!$fix) {
        $cmd = [...$cmd, '--dry-run', '--debug'];
    }

    io()->title('Running Rector' . ($fix ? '' : ' (**dry-run**)'));

    return analyze($cmd);
}

#[AsTask(namespace: TAPOMIX_NAMESPACE_QA, description: 'Run Twig-CS-Fixer', aliases: ['twig-cs'], enabled: EXPR_FRAMEWORK_SYMFONY . ' && ' . EXPR_ENV_DEV)]
function twigCsFixer(
    #[AsOption(shortcut: 'f', description: 'Really fix issues')]
    bool $fix = false,
): int {
    $binary = 'vendor/bin/twig-cs-fixer';

    if (!fs()->exists(buildLocalPath($binary))) {
        io()->warning('Binary twig-cs-fixer not found');

        return 0;
    }

    $cmd = [$binary, 'lint', '--debug'];
    if ($fix) {
        $cmd[] = '--fix';
    }

    io()->title('Running Twig-CS-Fixer' . ($fix ? '' : ' (**dry-run**)'));

    return analyze($cmd);
}
