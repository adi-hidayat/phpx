<?php

declare(strict_types=1);

namespace Phpx\Encoder;

use Phpx\Crypto\KeyManager;
use Phpx\Package\PackageReader;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Validates built PHPX packages in an output directory.
 */
final class BuildValidator
{
    public function __construct(
        private ?PackageReader $reader = null,
        private ?KeyManager $keyManager = null,
    ) {
        $this->reader ??= new PackageReader();
        $this->keyManager ??= new KeyManager();
    }

    /**
     * @param array<string, mixed>|null $keyProfile
     * @return array{
     *   valid: bool,
     *   total_protected: int,
     *   verified: int,
     *   failed: int,
     *   errors: list<array{path: string, error: string}>
     * }
     */
    public function validateDirectory(string $distDir, ?array $keyProfile = null): array
    {
        $root = realpath($distDir);
        if ($root === false || !is_dir($root)) {
            return [
                'valid' => false,
                'total_protected' => 0,
                'verified' => 0,
                'failed' => 1,
                'errors' => [['path' => $distDir, 'error' => 'Directory does not exist.']],
            ];
        }

        $totalProtected = 0;
        $verified = 0;
        $failed = 0;
        $errors = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $ext = strtolower($item->getExtension());
            if ($ext !== 'php' && $ext !== 'phpx') {
                continue;
            }

            $content = (string) file_get_contents($item->getPathname());
            if (!$this->reader->isPhpxPayload($content)) {
                continue;
            }

            $totalProtected++;
            $rel = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($root))), '/');

            try {
                $parsed = $this->reader->parse($content);
                $profile = $keyProfile ?? $this->keyManager->findByKeyId($parsed['key_id']);
                if ($profile === null) {
                    throw new \RuntimeException("No matching key profile found for key_id {$parsed['key_id']}");
                }

                // Full signature + AEAD decryption check
                $this->reader->verifyAndDecrypt($content, $profile);
                $verified++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = ['path' => $rel, 'error' => $e->getMessage()];
            }
        }

        return [
            'valid' => $failed === 0,
            'total_protected' => $totalProtected,
            'verified' => $verified,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function inspectFile(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new \RuntimeException("File not found: {$filePath}");
        }
        $content = (string) file_get_contents($filePath);
        if (!$this->reader->isPhpxPayload($content)) {
            return ['protected' => false, 'path' => $filePath];
        }

        $parsed = $this->reader->parse($content);
        $profile = $this->keyManager->findByKeyId($parsed['key_id']);
        $sigValid = $profile !== null ? $this->reader->verifySignature($content, $profile) : null;

        return [
            'protected' => true,
            'path' => $filePath,
            'has_stub' => $parsed['has_stub'],
            'version' => $parsed['version'],
            'min_php' => $parsed['min_php'],
            'license_required' => $parsed['license_required'],
            'key_id' => $parsed['key_id'],
            'file_id' => $parsed['file_id'],
            'ciphertext_bytes' => $parsed['ciphertext_len'],
            'signature_valid' => $sigValid,
        ];
    }
}
