<?php

declare(strict_types=1);

namespace Eightfold\Package\Tests;

use Eightfold\EfqsContracts\SubclassRationale;

use Override;

use PHPUnit\Framework\TestCase;

use RuntimeException;

use Symfony\Component\Process\Process;

#[SubclassRationale('PHPUnit test harness requires extending the test case base.')]
final class CheckTabsTest extends TestCase
{
    private string $root;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/check-tabs-' . sodium_bin2hex(random_bytes(8));
        if (!mkdir($this->root, 0777, true) && !is_dir($this->root)) {
            throw new RuntimeException('Unable to create test repository.');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $this->removeDirectory($this->root);
        }

        parent::tearDown();
    }

    public function test_tracked_file_deleted_from_worktree_is_skipped(): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        $this->write(
            'vendor/autoload.php',
            '<?php return require ' . var_export($autoload, true) . ';' . "\n",
        );
        $this->write('bin/check-tabs.php', $this->source('bin/check-tabs.php'));
        $this->write('deleted.txt', 'Tracked but deleted');

        $this->runCommand(['git', 'init', '--quiet', $this->root]);
        $this->runCommand(['git', '-C', $this->root, 'add', 'deleted.txt']);
        unlink($this->root . '/deleted.txt');

        $process = new Process([PHP_BINARY, $this->root . '/bin/check-tabs.php']);
        $process->run();

        parent::assertTrue($process->isSuccessful(), $process->getErrorOutput());
        parent::assertSame('', $process->getOutput());
        parent::assertSame('', $process->getErrorOutput());
    }

    /** @param list<string> $command */
    private function runCommand(array $command): void
    {
        $process = new Process($command);
        $process->run();

        parent::assertTrue($process->isSuccessful(), $process->getErrorOutput());
    }

    private function source(string $path): string
    {
        $contents = file_get_contents(dirname(__DIR__) . '/' . $path);
        if ($contents === false) {
            throw new RuntimeException("Unable to read test source: $path");
        }

        return $contents;
    }

    private function write(string $path, string $contents): void
    {
        $targetPath = $this->root . '/' . $path;
        $directory = dirname($targetPath);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create test directory: $directory");
        }

        if (file_put_contents($targetPath, $contents) === false) {
            throw new RuntimeException("Unable to write test file: $path");
        }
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
}
