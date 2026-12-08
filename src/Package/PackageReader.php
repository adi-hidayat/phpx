<?php

declare(strict_types=1);

namespace Phpx\Package;

use Phpx\Crypto\CryptoEngine;
use RuntimeException;

/**
 * Parses, inspects, verifies, and decrypts PHPX v1 packages.
 */
final class PackageReader
{
    private CryptoEngine $crypto;

    public function __construct(?CryptoEngine $crypto = null)
    {
        $this->crypto = $crypto ?? new CryptoEngine();
    }

    public function isPhpxPayload(string $content): bool
    {
        return $this->extractBinaryOffset($content) !== null;
    }

    private function extractBinaryOffset(string $content): ?int
    {
        if (str_starts_with($content, PackageFormat::MAGIC)) {
            return 0;
        }

        if (str_starts_with($content, PackageFormat::PHP_STUB_PREFIX)) {
            $haltPos = strpos($content, PackageFormat::PHP_HALT_MARKER, strlen(PackageFormat::PHP_STUB_PREFIX));
            if ($haltPos !== false && $haltPos < 1024) {
                $offset = $haltPos + strlen(PackageFormat::PHP_HALT_MARKER);
                if (substr($content, $offset, strlen(PackageFormat::MAGIC)) === PackageFormat::MAGIC) {
                    return $offset;
                }
            }
        }

        return null;
    }

    /**
     * @return array{
     *   has_stub: bool,
     *   version: int,
     *   flags: int,
     *   license_required: bool,
     *   min_php: string,
     *   key_id: string,
     *   file_id: string,
     *   nonce: string,
     *   ciphertext_len: int,
     *   ciphertext: string,
     *   signature: string,
     *   aad: string,
     *   signed_data: string
     * }
     */
    public function parse(string $content): array
    {
        $offset = $this->extractBinaryOffset($content);
        if ($offset === null) {
            throw new RuntimeException('Invalid PHPX package: bad magic header.');
        }

        $hasStub = $offset > 0;
        $binary = $hasStub ? substr($content, $offset) : $content;

        $minLen = PackageFormat::HEADER_SIZE + PackageFormat::SIGNATURE_SIZE;
        if (strlen($binary) < $minLen) {
            throw new RuntimeException('Invalid PHPX package: truncated data.');
        }

        $magic = substr($binary, 0, 4);
        if ($magic !== PackageFormat::MAGIC) {
            throw new RuntimeException('Invalid PHPX package: bad magic header.');
        }

        $unpacked = unpack('nversion/nflags/Nmin_php', substr($binary, 4, 8));
        $version = (int) $unpacked['version'];
        if ($version !== PackageFormat::VERSION) {
            throw new RuntimeException("Unsupported PHPX package version: {$version}");
        }

        $flags = (int) $unpacked['flags'];
        $minPhp = (int) $unpacked['min_php'];
        $keyId = substr($binary, 12, 16);
        $fileId = substr($binary, 28, 16);
        $nonce = substr($binary, 44, 24);
        $ctLenUnpacked = unpack('Nlen', substr($binary, 68, 4));
        $ciphertextLen = (int) $ctLenUnpacked['len'];

        $expectedTotal = PackageFormat::HEADER_SIZE + $ciphertextLen + PackageFormat::SIGNATURE_SIZE;
        if (strlen($binary) !== $expectedTotal) {
            throw new RuntimeException('Invalid PHPX package: length mismatch.');
        }

        $ciphertext = substr($binary, PackageFormat::HEADER_SIZE, $ciphertextLen);
        $signature = substr($binary, PackageFormat::HEADER_SIZE + $ciphertextLen, PackageFormat::SIGNATURE_SIZE);

        return [
            'has_stub' => $hasStub,
            'version' => $version,
            'flags' => $flags,
            'license_required' => ($flags & PackageFormat::FLAG_LICENSE_REQUIRED) !== 0,
            'min_php' => PackageFormat::decodePhpVersion($minPhp),
            'key_id' => bin2hex($keyId),
            'file_id' => bin2hex($fileId),
            'nonce' => $nonce,
            'ciphertext_len' => $ciphertextLen,
            'ciphertext' => $ciphertext,
            'signature' => $signature,
            'aad' => substr($binary, 0, 44),
            'signed_data' => substr($binary, 0, PackageFormat::HEADER_SIZE + $ciphertextLen),
        ];
    }

    /**
     * @param array<string, mixed> $keyProfile
     */
    public function verifySignature(string $content, array $keyProfile): bool
    {
        $parsed = $this->parse($content);
        $publicKey = base64_decode((string) $keyProfile['package_signing']['public'], true);
        if ($publicKey === false) {
            return false;
        }
        return $this->crypto->verify($parsed['signed_data'], $parsed['signature'], $publicKey);
    }

    /**
     * @param array<string, mixed> $keyProfile
     */
    public function verifyAndDecrypt(string $content, array $keyProfile): string
    {
        $parsed = $this->parse($content);

        if (!hash_equals($parsed['key_id'], (string) $keyProfile['key_id'])) {
            throw new RuntimeException("Key ID mismatch: package expects {$parsed['key_id']}.");
        }

        $publicKey = base64_decode((string) $keyProfile['package_signing']['public'], true);
        $masterKey = base64_decode((string) $keyProfile['master_key'], true);
        if ($publicKey === false || $masterKey === false) {
            throw new RuntimeException('Invalid key profile.');
        }

        if (!$this->crypto->verify($parsed['signed_data'], $parsed['signature'], $publicKey)) {
            throw new RuntimeException('PHPX package signature verification failed.');
        }

        $fileIdRaw = hex2bin($parsed['file_id']);
        if ($fileIdRaw === false) {
            throw new RuntimeException('Invalid file_id.');
        }

        $dek = $this->crypto->deriveFileKey($masterKey, $fileIdRaw);
        return $this->crypto->decrypt($parsed['ciphertext'], $parsed['nonce'], $dek, $parsed['aad']);
    }
}
