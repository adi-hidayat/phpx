<?php

declare(strict_types=1);

namespace Phpx\Crypto;

use RuntimeException;

/**
 * Cryptographic primitives for PHPX v1 using libsodium and HKDF-SHA-256.
 */
final class CryptoEngine
{
    public const HKDF_INFO = 'phpx-v1-file-key';
    public const MASTER_KEY_BYTES = 32;
    public const KEY_ID_BYTES = 16;
    public const FILE_ID_BYTES = 16;
    public const NONCE_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES; // 24
    public const SIGNATURE_BYTES = SODIUM_CRYPTO_SIGN_BYTES; // 64

    public function generateKeyId(): string
    {
        return random_bytes(self::KEY_ID_BYTES);
    }

    public function generateMasterKey(): string
    {
        return random_bytes(self::MASTER_KEY_BYTES);
    }

    /**
     * @return array{secret: string, public: string}
     */
    public function generateSigningKeyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();
        return [
            'secret' => sodium_crypto_sign_secretkey($pair),
            'public' => sodium_crypto_sign_publickey($pair),
        ];
    }

    public function deriveFileKey(string $masterKey, string $fileId): string
    {
        if (strlen($masterKey) !== self::MASTER_KEY_BYTES) {
            throw new RuntimeException('Master key must be exactly 32 bytes.');
        }
        if (strlen($fileId) !== self::FILE_ID_BYTES) {
            throw new RuntimeException('File ID must be exactly 16 bytes.');
        }

        return hash_hkdf('sha256', $masterKey, 32, self::HKDF_INFO, $fileId);
    }

    /**
     * @return array{nonce: string, ciphertext: string}
     */
    public function encrypt(string $plaintext, string $dek, string $aad): array
    {
        $nonce = random_bytes(self::NONCE_BYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $plaintext,
            $aad,
            $nonce,
            $dek
        );

        return [
            'nonce' => $nonce,
            'ciphertext' => $ciphertext,
        ];
    }

    public function decrypt(string $ciphertext, string $nonce, string $dek, string $aad): string
    {
        if (strlen($nonce) !== self::NONCE_BYTES) {
            throw new RuntimeException('Invalid nonce length.');
        }

        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            $ciphertext,
            $aad,
            $nonce,
            $dek
        );

        if ($plaintext === false) {
            throw new RuntimeException('AEAD decryption or authentication tag verification failed.');
        }

        return $plaintext;
    }

    public function sign(string $data, string $secretKey): string
    {
        return sodium_crypto_sign_detached($data, $secretKey);
    }

    public function verify(string $data, string $signature, string $publicKey): bool
    {
        if (strlen($signature) !== self::SIGNATURE_BYTES) {
            return false;
        }
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($signature, $data, $publicKey);
    }
}
