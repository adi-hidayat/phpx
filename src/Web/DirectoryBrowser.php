<?php

declare(strict_types=1);

namespace Phpx\Web;

use RuntimeException;

/**
 * Safe filesystem directory browser for the Web UI.
 */
final class DirectoryBrowser
{
    private string $defaultRoot;

    public function __construct(?string $defaultRoot = null)
    {
        $this->defaultRoot = $defaultRoot ?? dirname(__DIR__, 3);
        if (!is_dir($this->defaultRoot)) {
            $this->defaultRoot = '/';
        }
    }

    /**
     * @return array{
     *   current: string,
     *   parent: ?string,
     *   directories: list<array{name: string, path: string, is_php_project: bool}>
     * }
     */
    public function listDirectory(?string $path = null): array
    {
        $target = ($path !== null && trim($path) !== '') ? $path : $this->defaultRoot;
        $real = realpath($target);
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException("Directory not found: {$target}");
        }

        $parent = dirname($real);
        if ($parent === $real) {
            $parent = null;
        }

        $entries = @scandir($real);
        if ($entries === false) {
            throw new RuntimeException("Cannot read directory: {$real}");
        }

        $dirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $full = rtrim($real, '/') . '/' . $entry;
            if (!is_dir($full)) {
                continue;
            }
            $isProject = is_file($full . '/composer.json')
                || is_file($full . '/index.php')
                || is_file($full . '/artisan');

            $dirs[] = [
                'name' => $entry,
                'path' => $full,
                'is_php_project' => $isProject,
            ];
        }

        usort($dirs, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return [
            'current' => $real,
            'parent' => $parent,
            'directories' => $dirs,
        ];
    }

    public function createDirectory(string $parentPath, string $name): string
    {
        $parentReal = realpath($parentPath);
        if ($parentReal === false || !is_dir($parentReal)) {
            throw new RuntimeException("Parent directory not found: {$parentPath}");
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{1,100}$/', $name) || $name === '.' || $name === '..') {
            throw new RuntimeException('Invalid folder name.');
        }

        $newPath = rtrim($parentReal, '/') . '/' . $name;
        if (!is_dir($newPath) && !mkdir($newPath, 0755, true) && !is_dir($newPath)) {
            throw new RuntimeException("Failed to create directory: {$newPath}");
        }

        return $newPath;
    }
}
