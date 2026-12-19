<?php

declare(strict_types=1);

namespace Eightfold\Package;

use Composer\Semver\Semver;

use InvalidArgumentException;

use JsonException;

use LogicException;

use RuntimeException;

use SodiumException;

use Symfony\Component\Process\Process;

use Throwable;

final class StandardsSync
{
    private const string MAINTENANCE_MARKER = 'Maintained in 8fold/php-repo-skeleton';

    /** @var list<string> */
    private const array GROUPS = [
        'documents',
        'workflows',
        'dependabot',
        'quality',
        'tooling',
    ];

    /** @var list<string> */
    private const array QUALITY_FILES = [
        '.editorconfig',
        '.gitattributes',
        'phpcs.xml',
        'phpstan.neon',
        'phpunit.xml',
    ];

    /** @var list<string> */
    private const array TOOLING_FILES = [
        'bin/check-tabs.php',
        'bin/StandardsSync.php',
        'bin/sync-standards.php',
    ];

    private string $source;

    private string $target;

    /** @var array<string, string> */
    private array $targetShas = [];

    public function __construct(
        string $source,
        string $target = '',
        private readonly bool $dryRun = false,
        private readonly ?string $githubRepository = null,
        private readonly string $githubBinary = 'gh',
    ) {
        $resolvedSource = realpath($source);
        if ($resolvedSource === false || !is_dir($resolvedSource)) {
            throw new InvalidArgumentException("Source directory does not exist: $source");
        }

        $this->source = rtrim($resolvedSource, DIRECTORY_SEPARATOR);
        $this->target = rtrim($target, DIRECTORY_SEPARATOR);

        if ($this->githubRepository === null) {
            $resolvedTarget = realpath($target);
            if ($resolvedTarget === false || !is_dir($resolvedTarget)) {
                throw new InvalidArgumentException("Target directory does not exist: $target");
            }

            $this->target = rtrim($resolvedTarget, DIRECTORY_SEPARATOR);
        } elseif (preg_match('/^[^\/]+\/[^\/]+$/', $this->githubRepository) !== 1) {
            throw new InvalidArgumentException('GitHub repository must use owner/repository format.');
        }
    }

    /**
     * @param list<string> $groups
     *
     * @return list<string>
     */
    public function sync(array $groups = self::GROUPS): array
    {
        if ($groups === []) {
            $groups = self::GROUPS;
        }

        $unknownGroups = array_diff($groups, self::GROUPS);
        if ($unknownGroups !== []) {
            throw new InvalidArgumentException(
                'Unknown synchronization group: ' . implode(', ', $unknownGroups),
            );
        }

        $operations = [];
        foreach ($groups as $group) {
            $groupOperations = match ($group) {
                'documents' => $this->syncDocuments(),
                'workflows' => $this->syncWorkflows(),
                'dependabot' => $this->syncDependabot(),
                'quality' => $this->syncFiles(self::QUALITY_FILES),
                'tooling' => $this->syncFiles(self::TOOLING_FILES),
                default => throw new LogicException("Unsupported synchronization group: $group"),
            };

            $operations = array_merge($operations, $groupOperations);
        }

        return $operations;
    }

    /** @return list<string> */
    private function syncDocuments(): array
    {
        $files = glob($this->source . '/docs/*.md');
        if ($files === false) {
            $files = [];
        }

        sort($files);

        $paths = [];
        foreach ($files as $file) {
            $paths[] = 'docs/' . basename($file);
        }

        return $this->syncFiles($paths);
    }

    /** @return list<string> */
    private function syncDependabot(): array
    {
        if ($this->readTarget('composer.json') === null) {
            return ['Skipped dependabot: target has no composer.json.'];
        }

        return $this->syncFiles(['.github/dependabot.yml']);
    }

    /** @return list<string> */
    private function syncWorkflows(): array
    {
        $composerJson = $this->readTarget('composer.json');
        if ($composerJson === null) {
            return ['Skipped workflows: target has no composer.json.'];
        }

        $constraint = $this->phpConstraint($composerJson);
        if ($constraint === null) {
            return ['Skipped workflows: target composer.json has no PHP requirement.'];
        }

        $desired = [];
        $workflowFiles = glob($this->source . '/.github/workflows/is-deployable-php-*.yml');
        if ($workflowFiles === false) {
            $workflowFiles = [];
        }

        sort($workflowFiles);

        foreach ($workflowFiles as $workflowFile) {
            $filename = basename($workflowFile);
            $matched = preg_match(
                '/^is-deployable-php-(\d{2})(\d{2})(\d{2})\.yml$/',
                $filename,
                $matches,
            );
            if ($matched !== 1) {
                continue;
            }

            $version = (int) $matches[1] . '.' . (int) $matches[2] . '.' . (int) $matches[3];
            $path = '.github/workflows/' . $filename;

            try {
                $supported = Semver::satisfies($version, $constraint);
            } catch (Throwable $exception) {
                throw new InvalidArgumentException(
                    "Invalid PHP constraint in target composer.json: $constraint",
                    0,
                    $exception,
                );
            }

            if ($supported) {
                $desired[$path] = $this->readSource($path);
            }
        }

        $operations = [];
        foreach ($desired as $path => $contents) {
            $operations[] = $this->writeTarget($path, $contents);
        }

        foreach ($this->targetWorkflowPaths() as $path) {
            if (array_key_exists($path, $desired)) {
                continue;
            }

            $contents = $this->readTarget($path);
            if ($contents !== null && str_contains($contents, self::MAINTENANCE_MARKER)) {
                $operations[] = $this->deleteTarget($path);
            }
        }

        return $operations;
    }

    /**
     * @param list<string> $paths
     *
     * @return list<string>
     */
    private function syncFiles(array $paths): array
    {
        $operations = [];
        foreach ($paths as $path) {
            $operations[] = $this->writeTarget($path, $this->readSource($path));
        }

        return $operations;
    }

    private function phpConstraint(string $composerJson): ?string
    {
        try {
            $decoded = json_decode($composerJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Target composer.json is invalid JSON.', 0, $exception);
        }

        if (!is_array($decoded)) {
            return null;
        }

        $require = $decoded['require'] ?? null;
        if (!is_array($require)) {
            return null;
        }

        $constraint = $require['php'] ?? null;
        return is_string($constraint) && $constraint !== '' ? $constraint : null;
    }

    private function readSource(string $path): string
    {
        $contents = file_get_contents($this->source . '/' . $path);
        if ($contents === false) {
            throw new RuntimeException("Unable to read source file: $path");
        }

        return $contents;
    }

    private function readTarget(string $path): ?string
    {
        if ($this->githubRepository !== null) {
            return $this->readGithubFile($path);
        }

        $targetPath = $this->target . '/' . $path;
        if (!is_file($targetPath)) {
            return null;
        }

        $contents = file_get_contents($targetPath);
        if ($contents === false) {
            throw new RuntimeException("Unable to read target file: $path");
        }

        return $contents;
    }

    private function writeTarget(string $path, string $contents): string
    {
        $existing = $this->readTarget($path);
        if ($existing === $contents) {
            return "Unchanged $path";
        }

        $action = $existing === null ? 'create' : 'update';
        if ($this->dryRun) {
            return "Would $action $path";
        }

        if ($this->githubRepository !== null) {
            $this->writeGithubFile($path, $contents);
        } else {
            $targetPath = $this->target . '/' . $path;
            $directory = dirname($targetPath);
            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new RuntimeException("Unable to create target directory: $directory");
            }

            if (file_put_contents($targetPath, $contents) === false) {
                throw new RuntimeException("Unable to write target file: $path");
            }
        }

        return ucfirst($action) . "d $path";
    }

    private function deleteTarget(string $path): string
    {
        if ($this->dryRun) {
            return "Would delete $path";
        }

        if ($this->githubRepository !== null) {
            $sha = $this->targetShas[$path] ?? null;
            if ($sha === null) {
                throw new RuntimeException("Unable to delete $path without its GitHub SHA.");
            }

            $payload = $this->encodeJson([
                'message' => "ci: remove unsupported $path",
                'sha' => $sha,
            ]);
            $process = $this->runGh([
                'api',
                '-X',
                'DELETE',
                $this->githubEndpoint($path),
                '--input',
                '-',
            ], $payload);
            $this->assertGhSucceeded($process, "delete $path");
        } elseif (!unlink($this->target . '/' . $path)) {
            throw new RuntimeException("Unable to delete target file: $path");
        }

        return "Deleted $path";
    }

    /** @return list<string> */
    private function targetWorkflowPaths(): array
    {
        if ($this->githubRepository !== null) {
            return $this->githubWorkflowPaths();
        }

        $files = glob($this->target . '/.github/workflows/is-deployable-php-*.yml');
        if ($files === false) {
            $files = [];
        }

        $paths = [];
        foreach ($files as $file) {
            $paths[] = '.github/workflows/' . basename($file);
        }

        sort($paths);
        return $paths;
    }

    /** @return list<string> */
    private function githubWorkflowPaths(): array
    {
        $process = $this->runGh([
            'api',
            "repos/$this->githubRepository/contents/.github/workflows",
        ]);

        if (!$process->isSuccessful()) {
            if ($this->isNotFound($process)) {
                return [];
            }

            $this->assertGhSucceeded($process, 'list target workflows');
        }

        $decoded = $this->decodeJson($process->getOutput());
        $paths = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }

            $path = $item['path'] ?? null;
            if (
                is_string($path)
                && preg_match('/^\.github\/workflows\/is-deployable-php-\d{6}\.yml$/', $path) === 1
            ) {
                $paths[] = $path;
            }
        }

        sort($paths);
        return $paths;
    }

    private function readGithubFile(string $path): ?string
    {
        $process = $this->runGh(['api', $this->githubEndpoint($path)]);
        if (!$process->isSuccessful()) {
            if ($this->isNotFound($process)) {
                return null;
            }

            $this->assertGhSucceeded($process, "read $path");
        }

        $decoded = $this->decodeJson($process->getOutput());
        $content = $decoded['content'] ?? null;
        $sha = $decoded['sha'] ?? null;
        if (!is_string($content) || !is_string($sha)) {
            throw new RuntimeException("GitHub returned an invalid file response for $path.");
        }

        try {
            $contents = sodium_base642bin($content, SODIUM_BASE64_VARIANT_ORIGINAL, "\r\n");
        } catch (SodiumException $exception) {
            throw new RuntimeException("GitHub returned invalid base64 content for $path.", 0, $exception);
        }

        $this->targetShas[$path] = $sha;
        return $contents;
    }

    private function writeGithubFile(string $path, string $contents): void
    {
        $payload = [
            'message' => "ci: sync $path from php-repo-skeleton",
            'content' => sodium_bin2base64($contents, SODIUM_BASE64_VARIANT_ORIGINAL),
        ];

        $sha = $this->targetShas[$path] ?? null;
        if ($sha !== null) {
            $payload['sha'] = $sha;
        }

        $process = $this->runGh([
            'api',
            '-X',
            'PUT',
            $this->githubEndpoint($path),
            '--input',
            '-',
        ], $this->encodeJson($payload));
        $this->assertGhSucceeded($process, "write $path");
    }

    private function githubEndpoint(string $path): string
    {
        return "repos/$this->githubRepository/contents/$path";
    }

    /**
     * @param list<string> $arguments
     */
    private function runGh(array $arguments, ?string $input = null): Process
    {
        $process = new Process(array_merge([$this->githubBinary], $arguments));
        if ($input !== null) {
            $process->setInput($input);
        }

        $process->run();
        return $process;
    }

    private function assertGhSucceeded(Process $process, string $action): void
    {
        if ($process->isSuccessful()) {
            return;
        }

        $error = trim($process->getErrorOutput() . ' ' . $process->getOutput());
        throw new RuntimeException("Unable to $action in $this->githubRepository: $error");
    }

    private function isNotFound(Process $process): bool
    {
        return str_contains($process->getErrorOutput() . $process->getOutput(), 'Not Found');
    }

    /**
     * @param array<mixed> $payload
     */
    private function encodeJson(array $payload): string
    {
        try {
            return json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to encode GitHub request.', 0, $exception);
        }
    }

    /** @return array<mixed> */
    private function decodeJson(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('GitHub returned invalid JSON.', 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('GitHub returned an unexpected JSON response.');
        }

        return $decoded;
    }
}
