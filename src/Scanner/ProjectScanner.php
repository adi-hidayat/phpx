<?php

declare(strict_types=1);

namespace Phpx\Scanner;

use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Scans a PHP project directory (read-only) and produces a structured inventory.
 */
final class ProjectScanner
{
    /** @var list<string> */
    private const ALWAYS_SKIP_DIRS = ['.git', '.idea', '.vscode', 'node_modules'];

    /**
     * @param list<string> $excludePatterns
     * @return array{
     *   root: string,
     *   framework: string,
     *   frameworks_detected: list<string>,
     *   composer: array<string, mixed>,
     *   php_files: list<array{path: string, size: int}>,
     *   other_files: list<array{path: string, size: int}>,
     *   directories: list<string>
     * }
     */
    public function scan(string $projectDir, array $excludePatterns = [], bool $respectGitignore = true): array
    {
        $root = realpath($projectDir);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException("Project directory does not exist: {$projectDir}");
        }

        $composer = $this->readComposer($root);
        $frameworks = $this->detectFrameworks($root, $composer);
        $primaryFramework = $frameworks[0] ?? 'native';

        $gitignore = null;
        if ($respectGitignore) {
            $gitignore = new GitignoreMatcher();
            $gitignore->addFile($root . '/.gitignore', '');
        }

        $phpFiles = [];
        $otherFiles = [];
        $directories = [];

        $dirIterator = new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS);
        $filterIterator = new RecursiveCallbackFilterIterator(
            $dirIterator,
            function (SplFileInfo $current) use ($root, $excludePatterns, $gitignore): bool {
                $fullPath = $current->getPathname();
                $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($root))), '/');
                if ($relative === '') {
                    return true;
                }

                $isDir = $current->isDir();
                if ($this->shouldSkip($relative, $excludePatterns, $isDir, $gitignore)) {
                    return false;
                }

                if ($isDir && $gitignore !== null) {
                    $gitignore->addFile($fullPath . '/.gitignore', $relative);
                }

                return true;
            }
        );
        $iterator = new RecursiveIteratorIterator($filterIterator, RecursiveIteratorIterator::SELF_FIRST);

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $fullPath = $item->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($root))), '/');
            if ($relative === '') {
                continue;
            }

            if ($item->isDir()) {
                $directories[] = $relative;
                continue;
            }

            if (!$item->isFile()) {
                continue;
            }

            $entry = [
                'path' => $relative,
                'size' => $item->getSize(),
            ];

            if (strtolower($item->getExtension()) === 'php') {
                $phpFiles[] = $entry;
            } else {
                $otherFiles[] = $entry;
            }
        }

        usort($phpFiles, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        usort($otherFiles, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        sort($directories);

        return [
            'root' => $root,
            'framework' => $primaryFramework,
            'frameworks_detected' => $frameworks,
            'composer' => $composer,
            'php_files' => $phpFiles,
            'other_files' => $otherFiles,
            'directories' => $directories,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readComposer(string $root): array
    {
        $composerPath = $root . '/composer.json';
        if (!is_file($composerPath)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($composerPath), true);
        if (!is_array($data)) {
            return [];
        }

        return [
            'name' => $data['name'] ?? null,
            'require' => $data['require'] ?? [],
            'psr4' => $data['autoload']['psr-4'] ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $composer
     * @return list<string>
     */
    private function detectFrameworks(string $root, array $composer): array
    {
        $detected = [];
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];

        if (isset($require['laravel/framework']) || is_file($root . '/artisan')) {
            $detected[] = 'laravel';
        }
        if (isset($require['filament/filament'])) {
            $detected[] = 'filament';
        }
        if (isset($require['livewire/livewire'])) {
            $detected[] = 'livewire';
        }
        if (isset($require['codeigniter4/framework']) || is_file($root . '/spark')) {
            $detected[] = 'codeigniter4';
        }
        if (is_file($root . '/system/core/CodeIgniter.php')) {
            $detected[] = 'codeigniter3';
        }
        if (isset($require['symfony/framework-bundle'])) {
            $detected[] = 'symfony';
        }

        if ($detected === []) {
            $detected[] = 'native';
        }

        return $detected;
    }

    /**
     * @param list<string> $excludePatterns
     */
    private function shouldSkip(
        string $relative,
        array $excludePatterns,
        bool $isDir = false,
        ?GitignoreMatcher $gitignore = null
    ): bool {
        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if (in_array($part, self::ALWAYS_SKIP_DIRS, true)) {
                return true;
            }
        }

        foreach ($excludePatterns as $pattern) {
            $pattern = trim($pattern, '/');
            if ($pattern === '') {
                continue;
            }
            if ($relative === $pattern || str_starts_with($relative, $pattern . '/') || fnmatch($pattern, $relative)) {
                return true;
            }
        }

        if ($gitignore !== null && $gitignore->isIgnored($relative, $isDir)) {
            return true;
        }

        return false;
    }
}
