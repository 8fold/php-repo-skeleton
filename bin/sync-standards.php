<?php

declare(strict_types=1);

namespace Eightfold\Package\Bin;

use Eightfold\Package\StandardsSync;

use Throwable;

$options = getopt('', [
    'source:',
    'target:',
    'github-repository:',
    'only:',
    'dry-run',
    'help',
]);

if (array_key_exists('help', $options)) {
    fwrite(STDOUT, <<<'HELP'
Synchronize managed 8fold standards from a php-repo-skeleton checkout.

Usage:
  php bin/sync-standards.php --target=/path/to/repository [options]
  php bin/sync-standards.php --github-repository=owner/repository [options]

Options:
  --source=PATH               Skeleton checkout (defaults to this repository).
  --target=PATH               Local downstream repository to update.
  --github-repository=OWNER/REPO
                              GitHub repository to update through the gh CLI.
  --only=GROUPS               Comma-separated: documents, workflows, dependabot,
                              quality, tooling. Defaults to all groups.
  --dry-run                   Report changes without writing or deleting files.
  --help                      Show this help.

The GitHub mode requires gh authentication with contents write access. Local
mode never commits; review and commit the downstream changes separately.

HELP);
    exit(0);
}

$source = $options['source'] ?? dirname(__DIR__);
$target = $options['target'] ?? '';
$githubRepository = $options['github-repository'] ?? null;
$only = $options['only'] ?? null;

if (!is_string($source) || !is_string($target) || (!is_string($only) && $only !== null)) {
    fwrite(STDERR, "Invalid command options. Use --help for usage.\n");
    exit(1);
}

if (!is_string($githubRepository) && $githubRepository !== null) {
    fwrite(STDERR, "Invalid GitHub repository. Use --help for usage.\n");
    exit(1);
}

if (($target === '') === ($githubRepository === null)) {
    fwrite(STDERR, "Choose exactly one of --target or --github-repository.\n");
    exit(1);
}

$groups = $only === null || $only === ''
    ? []
    : array_map('trim', explode(',', $only));

$autoload = rtrim($source, DIRECTORY_SEPARATOR) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Dependencies are missing. Run composer install in the skeleton source first.\n");
    exit(1);
}

require $autoload;
require rtrim($source, DIRECTORY_SEPARATOR) . '/bin/StandardsSync.php';

try {
    $sync = new StandardsSync($source, $target, array_key_exists('dry-run', $options), $githubRepository);
    $operations = $sync->sync($groups);

    foreach ($operations as $operation) {
        fwrite(STDOUT, $operation . PHP_EOL);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Synchronization failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
