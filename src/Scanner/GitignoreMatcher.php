<?php

declare(strict_types=1);

namespace Phpx\Scanner;

/**
 * Parses and evaluates .gitignore rules (root and nested) against relative project paths.
 */
final class GitignoreMatcher
{
    /**
     * @var array<string, list<array{
     *   negated: bool,
     *   dir_only: bool,
     *   anchored: bool,
     *   regex: string
     * }>>
     */
    private array $rulesByDir = [];

    /**
     * Load a .gitignore file located at $dirRelative ('' for project root).
     */
    public function addFile(string $gitignorePath, string $dirRelative = ''): void
    {
        if (!is_file($gitignorePath) || !is_readable($gitignorePath)) {
            return;
        }

        $content = file_get_contents($gitignorePath);
        if ($content === false) {
            return;
        }

        $this->addRulesFromString($content, $dirRelative);
    }

    /**
     * Parse raw .gitignore content for a given directory prefix ('' for project root).
     */
    public function addRulesFromString(string $content, string $dirRelative = ''): void
    {
        $dirRelative = trim(str_replace('\\', '/', $dirRelative), '/');
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];

        $rules = $this->rulesByDir[$dirRelative] ?? [];

        foreach ($lines as $line) {
            $parsed = $this->parseLine($line);
            if ($parsed !== null) {
                $rules[] = $parsed;
            }
        }

        if ($rules !== []) {
            $this->rulesByDir[$dirRelative] = $rules;
        }
    }

    /**
     * Check whether a relative path (from project root) is ignored.
     */
    public function isIgnored(string $relativePath, bool $isDir = false): bool
    {
        $normalized = trim(str_replace('\\', '/', $relativePath), '/');
        if ($normalized === '' || $this->rulesByDir === []) {
            return false;
        }

        // If any ancestor directory is ignored, the path is ignored.
        $parts = explode('/', $normalized);
        $count = count($parts);
        $prefix = '';
        for ($i = 0; $i < $count - 1; $i++) {
            $prefix = $prefix === '' ? $parts[$i] : $prefix . '/' . $parts[$i];
            if ($this->matchesDirect($prefix, true)) {
                return true;
            }
        }

        return $this->matchesDirect($normalized, $isDir);
    }

    /**
     * Evaluate rules directly against a single path (without re-checking ancestors).
     */
    private function matchesDirect(string $normalized, bool $isDir): bool
    {
        $ignored = false;

        // Evaluate from outermost directory ('') to innermost ancestor directory
        $candidateDirs = [''];
        $parts = explode('/', $normalized);
        $prefix = '';
        for ($i = 0; $i < count($parts) - 1; $i++) {
            $prefix = $prefix === '' ? $parts[$i] : $prefix . '/' . $parts[$i];
            $candidateDirs[] = $prefix;
        }

        foreach ($candidateDirs as $baseDir) {
            $rules = $this->rulesByDir[$baseDir] ?? null;
            if ($rules === null) {
                continue;
            }

            $relToBase = $baseDir === ''
                ? $normalized
                : substr($normalized, strlen($baseDir) + 1);

            if ($relToBase === '') {
                continue;
            }

            $basename = basename($relToBase);

            foreach ($rules as $rule) {
                if ($rule['dir_only'] && !$isDir) {
                    continue;
                }

                $subject = $rule['anchored'] ? $relToBase : $basename;
                if (preg_match($rule['regex'], $subject) === 1) {
                    $ignored = !$rule['negated'];
                }
            }
        }

        return $ignored;
    }

    /**
     * @return ?array{negated: bool, dir_only: bool, anchored: bool, regex: string}
     */
    private function parseLine(string $line): ?array
    {
        // Strip unescaped trailing spaces/tabs
        $line = (string) preg_replace('/(?<!\\\\)[ \t]+$/', '', $line);
        if ($line === '') {
            return null;
        }

        // Comment line (unescaped #)
        if ($line[0] === '#') {
            return null;
        }

        $negated = false;
        if ($line[0] === '!') {
            $negated = true;
            $line = substr($line, 1);
            if ($line === '') {
                return null;
            }
        }

        // Unescape leading \# or \!
        if (str_starts_with($line, '\\#') || str_starts_with($line, '\\!')) {
            $line = substr($line, 1);
        }

        // Unescape trailing "\ "
        $line = str_replace('\\ ', ' ', $line);

        $dirOnly = false;
        if (str_ends_with($line, '/') && !str_ends_with($line, '\\/')) {
            $dirOnly = true;
            $line = rtrim($line, '/');
            if ($line === '') {
                return null;
            }
        }

        $anchored = str_contains($line, '/');
        $pattern = ltrim($line, '/');
        if ($pattern === '') {
            return null;
        }

        $regex = $this->globToRegex($pattern);

        return [
            'negated' => $negated,
            'dir_only' => $dirOnly,
            'anchored' => $anchored,
            'regex' => $regex,
        ];
    }

    private function globToRegex(string $pattern): string
    {
        $len = strlen($pattern);
        $regex = '^';
        $i = 0;

        while ($i < $len) {
            $char = $pattern[$i];

            if ($char === '\\' && $i + 1 < $len) {
                $regex .= preg_quote($pattern[$i + 1], '#');
                $i += 2;
                continue;
            }

            if ($char === '*') {
                if ($i + 1 < $len && $pattern[$i + 1] === '*') {
                    $prevIsSlashOrStart = ($i === 0 || $pattern[$i - 1] === '/');
                    $nextIndex = $i + 2;
                    if ($prevIsSlashOrStart && $nextIndex < $len && $pattern[$nextIndex] === '/') {
                        // "**/" matches zero or more directories
                        $regex .= '(?:.+/)?';
                        $i += 3;
                        continue;
                    }
                    if ($prevIsSlashOrStart && $nextIndex === $len) {
                        // Trailing "**" matches everything
                        $regex .= '.*';
                        $i += 2;
                        continue;
                    }
                    $regex .= '.*';
                    $i += 2;
                    continue;
                }

                $regex .= '[^/]*';
                $i++;
                continue;
            }

            if ($char === '?') {
                $regex .= '[^/]';
                $i++;
                continue;
            }

            if ($char === '[') {
                $close = strpos($pattern, ']', $i + 1);
                if ($close !== false) {
                    $classBody = substr($pattern, $i + 1, $close - $i - 1);
                    if ($classBody !== '' && $classBody[0] === '!') {
                        $classBody = '^' . substr($classBody, 1);
                    }
                    $regex .= '[' . str_replace('#', '\\#', $classBody) . ']';
                    $i = $close + 1;
                    continue;
                }
            }

            $regex .= preg_quote($char, '#');
            $i++;
        }

        return '#' . $regex . '$#';
    }
}
