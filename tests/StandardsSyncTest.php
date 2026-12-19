<?php

declare(strict_types=1);

namespace Eightfold\Package\Tests;

use Eightfold\EfqsContracts\SubclassRationale;

use Eightfold\Package\StandardsSync;

use Override;

use PHPUnit\Framework\TestCase;

use RuntimeException;

use Symfony\Component\Process\Process;

#[SubclassRationale('PHPUnit test harness requires extending the test case base.')]
final class StandardsSyncTest extends TestCase
{
    private string $target;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->target = sys_get_temp_dir() . '/standards-sync-' . sodium_bin2hex(random_bytes(8));
        if (!mkdir($this->target, 0777, true) && !is_dir($this->target)) {
            throw new RuntimeException('Unable to create test target directory.');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_dir($this->target)) {
            $this->removeDirectory($this->target);
        }

        parent::tearDown();
    }

    public function test_dry_run_does_not_modify_target(): void
    {
        $this->write('composer.json', '{"require":{"php":"^8.6"}}');
        $obsoletePath = '.github/workflows/is-deployable-php-080500.yml';
        $obsoleteContents = "# Maintained in 8fold/php-repo-skeleton\nold\n";
        $this->write($obsoletePath, $obsoleteContents);

        $sync = new StandardsSync(dirname(__DIR__), $this->target, true);
        $operations = $sync->sync();

        parent::assertContains('Would delete ' . $obsoletePath, $operations);
        parent::assertContains('Would create docs/issue-triage.md', $operations);
        parent::assertSame($obsoleteContents, $this->read($obsoletePath));
        parent::assertFileDoesNotExist($this->target . '/docs/issue-triage.md');
        parent::assertFileDoesNotExist(
            $this->target . '/.github/workflows/is-deployable-php-080600.yml',
        );
    }

    public function test_local_sync_selects_workflows_and_preserves_project_files(): void
    {
        $composerJson = '{"require":{"php":"~8.5.0"}}';
        $this->write('composer.json', $composerJson);
        $this->write('README.md', 'Project documentation');
        $this->write('docs/project.md', 'Project-specific documentation');

        $sync = new StandardsSync(dirname(__DIR__), $this->target);
        $sync->sync();

        $php85 = '.github/workflows/is-deployable-php-080500.yml';
        $php86 = '.github/workflows/is-deployable-php-080600.yml';
        parent::assertSame($this->source($php85), $this->read($php85));
        parent::assertFileDoesNotExist($this->target . '/' . $php86);
        parent::assertSame($this->source('docs/issue-triage.md'), $this->read('docs/issue-triage.md'));
        parent::assertSame($this->source('.editorconfig'), $this->read('.editorconfig'));
        parent::assertSame($composerJson, $this->read('composer.json'));
        parent::assertSame('Project documentation', $this->read('README.md'));
        parent::assertSame('Project-specific documentation', $this->read('docs/project.md'));
    }

    public function test_workflow_sync_removes_only_obsolete_managed_workflows(): void
    {
        $this->write('composer.json', '{"require":{"php":"^8.6"}}');
        $managedPath = '.github/workflows/is-deployable-php-080500.yml';
        $unmanagedPath = '.github/workflows/is-deployable-php-080400.yml';
        $this->write($managedPath, "# Maintained in 8fold/php-repo-skeleton\nold\n");
        $this->write($unmanagedPath, 'project-owned workflow');

        $sync = new StandardsSync(dirname(__DIR__), $this->target);
        $sync->sync(['workflows']);

        parent::assertFileDoesNotExist($this->target . '/' . $managedPath);
        parent::assertSame('project-owned workflow', $this->read($unmanagedPath));
        parent::assertFileExists(
            $this->target . '/.github/workflows/is-deployable-php-080600.yml',
        );
    }

    public function test_github_sync_creates_supported_and_deletes_obsolete_workflows(): void
    {
        $this->write('fake-bin/gh', $this->source('tests/fixtures/gh'));
        chmod($this->target . '/fake-bin/gh', 0755);

        $originalState = getenv('FAKE_GH_STATE');
        $_ENV['FAKE_GH_STATE'] = $_SERVER['FAKE_GH_STATE'] = $this->target;

        try {
            $sync = new StandardsSync(
                dirname(__DIR__),
                '',
                false,
                'example/site',
                $this->target . '/fake-bin/gh',
            );
            $operations = $sync->sync(['workflows']);

            parent::assertContains(
                'Created .github/workflows/is-deployable-php-080600.yml',
                $operations,
                var_export($operations, true),
            );
            parent::assertContains('Deleted .github/workflows/is-deployable-php-080500.yml', $operations);

            $put = $this->decodeJson($this->read('request-put.json'));
            $content = $put['content'] ?? null;
            parent::assertIsString($content);
            parent::assertArrayNotHasKey('sha', $put);
            parent::assertSame(
                $this->source('.github/workflows/is-deployable-php-080600.yml'),
                sodium_base642bin($content, SODIUM_BASE64_VARIANT_ORIGINAL),
            );

            $delete = $this->decodeJson($this->read('request-delete.json'));
            parent::assertSame('old-workflow-sha', $delete['sha'] ?? null);
        } finally {
            $this->restoreEnvironment('FAKE_GH_STATE', $originalState);
        }
    }

    public function test_command_syncs_only_requested_group(): void
    {
        $process = new Process([
            PHP_BINARY,
            dirname(__DIR__) . '/bin/sync-standards.php',
            '--target=' . $this->target,
            '--only=documents',
        ]);
        $process->run();

        parent::assertTrue($process->isSuccessful(), $process->getErrorOutput());
        parent::assertSame($this->source('docs/issue-triage.md'), $this->read('docs/issue-triage.md'));
        parent::assertFileDoesNotExist($this->target . '/.editorconfig');
        parent::assertFileDoesNotExist($this->target . '/.github/dependabot.yml');
    }

    /** @return array<mixed> */
    private function decodeJson(string $json): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('Test response is not a JSON object.');
        }

        return $decoded;
    }

    private function restoreEnvironment(string $name, string|false $value): void
    {
        if ($value === false) {
            unset($_ENV[$name], $_SERVER[$name]);
            return;
        }

        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    private function removeDirectory(string $directory): void
    {
        $items = scandir($directory);
        if ($items === false) {
            throw new RuntimeException("Unable to list test directory: $directory");
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }

    private function source(string $path): string
    {
        $contents = file_get_contents(dirname(__DIR__) . '/' . $path);
        if ($contents === false) {
            throw new RuntimeException("Unable to read test source: $path");
        }

        return $contents;
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($this->target . '/' . $path);
        if ($contents === false) {
            throw new RuntimeException("Unable to read test target: $path");
        }

        return $contents;
    }

    private function write(string $path, string $contents): void
    {
        $targetPath = $this->target . '/' . $path;
        $directory = dirname($targetPath);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create test directory: $directory");
        }

        if (file_put_contents($targetPath, $contents) === false) {
            throw new RuntimeException("Unable to write test file: $path");
        }
    }
}
