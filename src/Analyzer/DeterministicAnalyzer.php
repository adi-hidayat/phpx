<?php

declare(strict_types=1);

namespace Phpx\Analyzer;

use Phpx\Config\ProtectionPolicy;
use Phpx\Parser\AstParser;

/**
 * Deterministic static analysis rules for generating protection plans.
 */
final class DeterministicAnalyzer
{
    public function __construct(private ?AstParser $parser = null)
    {
        $this->parser ??= new AstParser();
    }

    /**
     * @param array<string, mixed> $scanResult Output of ProjectScanner::scan()
     * @return array{
     *   framework: string,
     *   policy: ProtectionPolicy,
     *   recommendations: list<array{path: string, mode: string, reason: string}>,
     *   syntax_errors: list<array{path: string, error: string}>,
     *   reflection_files: list<string>
     * }
     */
    public function analyze(array $scanResult): array
    {
        $framework = (string) ($scanResult['framework'] ?? 'native');
        $root = (string) $scanResult['root'];
        $policy = ProtectionPolicy::forFramework($framework);

        $recommendations = [];
        $syntaxErrors = [];
        $reflectionFiles = [];

        foreach ($scanResult['php_files'] as $file) {
            $rel = (string) $file['path'];
            $full = $root . '/' . $rel;
            $mode = $policy->resolveMode($rel);

            // Skip AST parsing vendor/ to keep analysis fast
            if (str_starts_with($rel, 'vendor/')) {
                continue;
            }

            $source = (string) file_get_contents($full);
            $ast = $this->parser->parseSource($source);

            if (!$ast['valid']) {
                $syntaxErrors[] = ['path' => $rel, 'error' => (string) $ast['error']];
                $policy->fileOverrides[$rel] = ProtectionPolicy::MODE_PRESERVE;
                $recommendations[] = [
                    'path' => $rel,
                    'mode' => ProtectionPolicy::MODE_PRESERVE,
                    'reason' => 'Syntax error detected; preserved to avoid breaking build.',
                ];
                continue;
            }

            if ($ast['uses_reflection']) {
                $reflectionFiles[] = $rel;
                $recommendations[] = [
                    'path' => $rel,
                    'mode' => $mode,
                    'reason' => 'Uses reflection (' . implode(', ', $ast['reflection_symbols']) . '); public symbols preserved.',
                ];
            } else {
                $recommendations[] = [
                    'path' => $rel,
                    'mode' => $mode,
                    'reason' => $mode === ProtectionPolicy::MODE_ENCRYPT
                        ? 'Business logic candidate for encryption.'
                        : "Framework/bootstrap file ({$framework}) set to {$mode}.",
                ];
            }
        }

        return [
            'framework' => $framework,
            'policy' => $policy,
            'recommendations' => $recommendations,
            'syntax_errors' => $syntaxErrors,
            'reflection_files' => $reflectionFiles,
        ];
    }
}
