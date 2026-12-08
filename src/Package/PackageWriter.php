<?php

declare(strict_types=1);

namespace Phpx\Package;

use Phpx\Crypto\CryptoEngine;
use RuntimeException;

/**
 * Serializes, encrypts, and signs PHP source into PHPX v1 packages.
 */
final class PackageWriter
{
    private CryptoEngine $crypto;

    public function __construct(?CryptoEngine $crypto = null)
    {
        $this->crypto = $crypto ?? new CryptoEngine();
    }

    /**
     * @param array<string, mixed> $keyProfile Key profile from KeyManager
     */
    public function encodeSource(
        string $phpSource,
        array $keyProfile,
        string $relativePath,
        int $flags = 0,
        int $minPhpVersion = 0x08030000,
        bool $withPhpStub = true,
        ?string $customStub = null
    ): string {
        $keyId = hex2bin((string) $keyProfile['key_id']);
        $masterKey = base64_decode((string) $keyProfile['master_key'], true);
        $signingSecret = base64_decode((string) $keyProfile['package_signing']['secret'], true);

        if ($keyId === false || strlen($keyId) !== CryptoEngine::KEY_ID_BYTES) {
            throw new RuntimeException('Invalid key_id in key profile.');
        }
        if ($masterKey === false || $signingSecret === false) {
            throw new RuntimeException('Invalid key material in key profile.');
        }

        // Deterministic file_id from key_id + relativePath for reproducible builds
        $fileId = substr(hash('sha256', $keyId . '|' . $relativePath, true), 0, CryptoEngine::FILE_ID_BYTES);
        $dek = $this->crypto->deriveFileKey($masterKey, $fileId);

        // Pre-build header prefix (without ciphertext_len yet) as AAD
        $headerPrefix = pack(
            'a4nnN',
            PackageFormat::MAGIC,
            PackageFormat::VERSION,
            $flags,
            $minPhpVersion
        ) . $keyId . $fileId;

        // Encrypt using headerPrefix as AAD
        $encrypted = $this->crypto->encrypt($phpSource, $dek, $headerPrefix);
        $ciphertext = $encrypted['ciphertext'];
        $nonce = $encrypted['nonce'];

        $header = $headerPrefix . $nonce . pack('N', strlen($ciphertext));
        $bodyToSign = $header . $ciphertext;
        $signature = $this->crypto->sign($bodyToSign, $signingSecret);

        $binary = $bodyToSign . $signature;

        if (!$withPhpStub) {
            return $binary;
        }

        return ($customStub ?? PackageFormat::PHP_STUB) . $binary;
    }
}
