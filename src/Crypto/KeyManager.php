<?php

declare(strict_types=1);

namespace Phpx\Crypto;

use InvalidArgumentException;
use RuntimeException;

/**
 * Manages named PHPX key profiles stored in storage/keys/.
 */
final class KeyManager
{
    private string $keyDir;
    private CryptoEngine $crypto;

    public function __construct(?string $keyDir = null, ?CryptoEngine $crypto = null)
    {
        $this->keyDir = rtrim($keyDir ?? dirname(__DIR__, 2) . '/storage/keys', '/');
        $this->crypto = $crypto ?? new CryptoEngine();

        if (!is_dir($this->keyDir) && !mkdir($this->keyDir, 0700, true) && !is_dir($this->keyDir)) {
            throw new RuntimeException("Failed to create key directory: {$this->keyDir}");
        }
    }

    public function getKeyDir(): string
    {
        return $this->keyDir;
    }

    /**
     * @return array<string, mixed>
     */
    public function create(string $name, string $description = ''): array
    {
        $this->validateName($name);
        $path = $this->profilePath($name);
        if (file_exists($path)) {
            throw new RuntimeException("Key profile '{$name}' already exists.");
        }

        $keyId = $this->crypto->generateKeyId();
        $masterKey = $this->crypto->generateMasterKey();
        $pkgSign = $this->crypto->generateSigningKeyPair();
        $licSign = $this->crypto->generateSigningKeyPair();

        $profile = [
            'name' => $name,
            'description' => $description,
            'created_at' => gmdate('c'),
            'key_id' => bin2hex($keyId),
            'master_key' => base64_encode($masterKey),
            'package_signing' => [
                'public' => base64_encode($pkgSign['public']),
                'secret' => base64_encode($pkgSign['secret']),
            ],
            'license_signing' => [
                'public' => base64_encode($licSign['public']),
                'secret' => base64_encode($licSign['secret']),
            ],
        ];

        $json = json_encode($profile, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        file_put_contents($path, $json);
        @chmod($path, 0600);

        return $profile;
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $name): array
    {
        $this->validateName($name);
        $path = $this->profilePath($name);
        if (!is_file($path)) {
            throw new RuntimeException("Key profile '{$name}' not found.");
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        return $data;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByKeyId(string $keyIdHex): ?array
    {
        foreach ($this->list() as $summary) {
            if (hash_equals($summary['key_id'], strtolower($keyIdHex))) {
                return $this->get($summary['name']);
            }
        }
        return null;
    }

    /**
     * @return list<array{name: string, description: string, created_at: string, key_id: string, package_public_key: string, license_public_key: string}>
     */
    public function list(): array
    {
        $files = glob($this->keyDir . '/*.json') ?: [];
        sort($files);
        $result = [];

        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data) || !isset($data['name'], $data['key_id'])) {
                continue;
            }
            $result[] = [
                'name' => (string) $data['name'],
                'description' => (string) ($data['description'] ?? ''),
                'created_at' => (string) ($data['created_at'] ?? ''),
                'key_id' => (string) $data['key_id'],
                'package_public_key' => (string) ($data['package_signing']['public'] ?? ''),
                'license_public_key' => (string) ($data['license_signing']['public'] ?? ''),
            ];
        }

        return $result;
    }

    public function delete(string $name): void
    {
        $this->validateName($name);
        $path = $this->profilePath($name);
        if (!is_file($path)) {
            throw new RuntimeException("Key profile '{$name}' not found.");
        }
        unlink($path);
    }

    /**
     * Returns runtime php.ini directives (without private signing keys!).
     *
     * @return array{ini: string, master_key_hex: string, package_public_key_hex: string, license_public_key_hex: string, key_id: string}
     */
    public function exportLoaderConfig(string $name): array
    {
        $profile = $this->get($name);
        $masterHex = bin2hex((string) base64_decode($profile['master_key'], true));
        $pkgPubHex = bin2hex((string) base64_decode($profile['package_signing']['public'], true));
        $licPubHex = bin2hex((string) base64_decode($profile['license_signing']['public'], true));

        $ini = implode("\n", [
            "; PHPX Runtime Loader Configuration for profile: {$profile['name']}",
            "; Key ID: {$profile['key_id']}",
            "extension=phpx.so",
            "phpx.master_key={$masterHex}",
            "phpx.public_key={$pkgPubHex}",
            "phpx.license_public_key={$licPubHex}",
            "; phpx.license_file=/path/to/license.lic",
        ]);

        return [
            'key_id' => $profile['key_id'],
            'master_key_hex' => $masterHex,
            'package_public_key_hex' => $pkgPubHex,
            'license_public_key_hex' => $licPubHex,
            'ini' => $ini,
        ];
    }

    private function validateName(string $name): void
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $name)) {
            throw new InvalidArgumentException('Key profile name must match [a-zA-Z0-9_-]{1,64}.');
        }
    }

    private function profilePath(string $name): string
    {
        return $this->keyDir . '/' . $name . '.json';
    }
}
