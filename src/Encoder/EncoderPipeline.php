<?php

declare(strict_types=1);

namespace Phpx\Encoder;

use Phpx\Config\ProtectionPolicy;
use Phpx\Package\PackageFormat;
use Phpx\Package\PackageWriter;
use Phpx\Runtime\PureRuntimeGenerator;
use Phpx\Scanner\ProjectScanner;
use Phpx\Transformer\CodeTransformer;
use RuntimeException;

/**
 * Orchestrates scanning, transformation, encryption, packaging, and validation.
 */
final class EncoderPipeline
{
    public function __construct(
        private ?ProjectScanner $scanner = null,
        private ?CodeTransformer $transformer = null,
        private ?PackageWriter $writer = null,
        private ?BuildValidator $validator = null,
        private ?PureRuntimeGenerator $runtimeGenerator = null,
    ) {
        $this->scanner ??= new ProjectScanner();
        $this->transformer ??= new CodeTransformer();
        $this->writer ??= new PackageWriter();
        $this->validator ??= new BuildValidator();
        $this->runtimeGenerator ??= new PureRuntimeGenerator();
    }

    /**
     * @param array<string, mixed> $keyProfile
     * @param array{
     *   obfuscate_before_encrypt?: bool,
     *   rename_local_vars?: bool,
     *   require_license?: bool,
     *   distribution_strategy?: string,
     *   min_php_major?: int,
     *   min_php_minor?: int,
     *   with_php_stub?: bool,
     *   clean_output?: bool
     * } $options
     * @return array<string, mixed>
     */
    public function encode(
        string $sourceDir,
        string $outputDir,
        array $keyProfile,
        ?ProtectionPolicy $policy = null,
        array $options = []
    ): array {
        $sourceReal = realpath($sourceDir);
        if ($sourceReal === false || !is_dir($sourceReal)) {
            throw new RuntimeException("Source directory does not exist: {$sourceDir}");
        }

        if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
            throw new RuntimeException("Cannot create output directory: {$outputDir}");
        }
        $outputReal = realpath($outputDir);
        if ($outputReal === false) {
            throw new RuntimeException("Cannot resolve output directory: {$outputDir}");
        }

        if ($sourceReal === $outputReal) {
            throw new RuntimeException('Output directory cannot be the same as the source directory.');
        }
        if (str_starts_with($sourceReal . '/', $outputReal . '/')) {
            throw new RuntimeException('Output directory cannot be a parent of the source directory.');
        }

        // If outputDir is inside sourceDir (e.g. ./project/dist), exclude it from scanning
        $extraExcludes = [];
        if (str_starts_with($outputReal . '/', $sourceReal . '/')) {
            $extraExcludes[] = ltrim(substr($outputReal, strlen($sourceReal)), '/');
        }

        $scan = $this->scanner->scan($sourceReal, $extraExcludes);
        $policy ??= ProtectionPolicy::forFramework($scan['framework']);

        $obfuscateBeforeEncrypt = (bool) ($options['obfuscate_before_encrypt'] ?? true);
        $renameLocalVars = (bool) ($options['rename_local_vars'] ?? true);
        $requireLicense = (bool) ($options['require_license'] ?? false);
        $withPhpStub = (bool) ($options['with_php_stub'] ?? true);
        $strategy = (string) ($options['distribution_strategy'] ?? PackageFormat::STRATEGY_NATIVE);
        if (!in_array($strategy, PackageFormat::STRATEGIES, true)) {
            throw new RuntimeException("Invalid distribution strategy: {$strategy}");
        }

        $runtimeFile = null;
        if ($strategy !== PackageFormat::STRATEGY_NATIVE) {
            $runtimePath = $outputReal . '/_phpx/runtime.php';
            $this->ensureParentDir($runtimePath);
            file_put_contents($runtimePath, $this->runtimeGenerator->generate($keyProfile, $strategy));
            $runtimeFile = '_phpx/runtime.php';
        }
        $minPhp = PackageFormat::encodePhpVersion(
            (int) ($options['min_php_major'] ?? 8),
            (int) ($options['min_php_minor'] ?? 3),
            0
        );
        $flags = $requireLicense ? PackageFormat::FLAG_LICENSE_REQUIRED : 0;

        $stats = [
            'encrypted' => 0,
            'obfuscated' => 0,
            'preserved' => 0,
            'excluded' => 0,
            'assets_copied' => 0,
            'errors' => [],
        ];
        $processedFiles = [];

        foreach ($scan['php_files'] as $file) {
            $rel = $file['path'];
            $mode = $policy->resolveMode($rel);

            if ($mode === ProtectionPolicy::MODE_EXCLUDE) {
                $stats['excluded']++;
                $processedFiles[] = ['path' => $rel, 'mode' => 'exclude', 'status' => 'skipped'];
                continue;
            }

            $srcPath = $sourceReal . '/' . $rel;
            $dstPath = $outputReal . '/' . $rel;
            $this->ensureParentDir($dstPath);

            try {
                $content = (string) file_get_contents($srcPath);

                if ($mode === ProtectionPolicy::MODE_PRESERVE) {
                    file_put_contents($dstPath, $content);
                    $stats['preserved']++;
                    $processedFiles[] = ['path' => $rel, 'mode' => 'preserve', 'status' => 'ok'];
                    continue;
                }

                if ($mode === ProtectionPolicy::MODE_OBFUSCATE) {
                    $transformed = $this->transformer->transform($content, $renameLocalVars);
                    file_put_contents($dstPath, $transformed);
                    $stats['obfuscated']++;
                    $processedFiles[] = ['path' => $rel, 'mode' => 'obfuscate', 'status' => 'ok'];
                    continue;
                }

                // MODE_ENCRYPT
                $payloadSource = $obfuscateBeforeEncrypt
                    ? $this->transformer->transform($content, $renameLocalVars)
                    : $content;

                $depth = substr_count($rel, '/');
                $runtimeRel = ($depth > 0 ? str_repeat('../', $depth) : '') . '_phpx/runtime.php';
                $stub = PackageFormat::buildStub($strategy, $runtimeRel);

                $encoded = $this->writer->encodeSource(
                    $payloadSource,
                    $keyProfile,
                    $rel,
                    $flags,
                    $minPhp,
                    $withPhpStub,
                    $stub
                );

                file_put_contents($dstPath, $encoded);
                $stats['encrypted']++;
                $processedFiles[] = ['path' => $rel, 'mode' => 'encrypt', 'status' => 'ok'];
            } catch (\Throwable $e) {
                $stats['errors'][] = ['path' => $rel, 'error' => $e->getMessage()];
                $processedFiles[] = ['path' => $rel, 'mode' => $mode, 'status' => 'error', 'error' => $e->getMessage()];
            }
        }

        // Copy non-PHP files unless excluded by policy
        foreach ($scan['other_files'] as $file) {
            $rel = $file['path'];
            if ($policy->resolveMode($rel) === ProtectionPolicy::MODE_EXCLUDE) {
                $stats['excluded']++;
                continue;
            }
            $srcPath = $sourceReal . '/' . $rel;
            $dstPath = $outputReal . '/' . $rel;
            $this->ensureParentDir($dstPath);
            copy($srcPath, $dstPath);
            $stats['assets_copied']++;
        }

        $validation = $this->validator->validateDirectory($outputReal, $keyProfile);

        return [
            'success' => $stats['errors'] === [] && $validation['valid'],
            'source' => $sourceReal,
            'output' => $outputReal,
            'framework' => $scan['framework'],
            'strategy' => $strategy,
            'runtime_file' => $runtimeFile,
            'key_id' => $keyProfile['key_id'],
            'stats' => $stats,
            'validation' => $validation,
            'files' => $processedFiles,
            'built_at' => gmdate('c'),
        ];
    }

    private function ensureParentDir(string $filePath): void
    {
        $dir = dirname($filePath);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException("Failed to create directory: {$dir}");
        }
    }
}
