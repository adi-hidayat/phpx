<?php

declare(strict_types=1);

namespace Phpx\License;

use Phpx\Crypto\CryptoEngine;
use RuntimeException;

/**
 * Generates and verifies Ed25519-signed offline license files (.lic).
 */
final class LicenseManager
{
    public function __construct(private ?CryptoEngine $crypto = null)
    {
        $this->crypto ??= new CryptoEngine();
    }

    /**
     * @param array<string, mixed> $keyProfile
     * @param array{
     *   type?: string,
     *   customer?: string,
     *   domains?: list<string>,
     *   server_fingerprint?: string,
     *   expires_at?: int|string|null,
     *   grace_days?: int,
     *   features?: list<string>
     * } $attributes
     */
    public function create(array $keyProfile, array $attributes): string
    {
        $secretKey = base64_decode((string) $keyProfile['license_signing']['secret'], true);
        if ($secretKey === false) {
            throw new RuntimeException('Invalid license signing secret key.');
        }

        $expiresAt = $attributes['expires_at'] ?? null;
        if (is_string($expiresAt) && $expiresAt !== '') {
            $ts = strtotime($expiresAt);
            if ($ts === false) {
                throw new RuntimeException("Invalid expires_at date: {$expiresAt}");
            }
            $expiresAt = $ts;
        }

        $payload = [
            'license_id' => bin2hex(random_bytes(8)),
            'key_id' => $keyProfile['key_id'],
            'type' => (string) ($attributes['type'] ?? 'commercial'),
            'customer' => (string) ($attributes['customer'] ?? 'Internal'),
            'domains' => array_values(array_filter(array_map('trim', $attributes['domains'] ?? []))),
            'server_fingerprint' => (string) ($attributes['server_fingerprint'] ?? ''),
            'issued_at' => time(),
            'expires_at' => $expiresAt !== null ? (int) $expiresAt : 0,
            'grace_days' => (int) ($attributes['grace_days'] ?? 0),
            'features' => array_values($attributes['features'] ?? []),
        ];

        $payloadRaw = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = base64_encode($this->crypto->sign($payloadRaw, $secretKey));

        $envelope = [
            'format' => 'phpx-license-v1',
            'payload' => $payload,
            'payload_raw' => $payloadRaw,
            'signature' => $signature,
        ];

        return json_encode($envelope, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * @param array<string, mixed> $keyProfile
     * @return array{valid: bool, status: string, reason: ?string, payload: array<string, mixed>}
     */
    public function verify(string $licenseJson, array $keyProfile, ?string $currentDomain = null, ?int $now = null): array
    {
        $now ??= time();
        $data = json_decode($licenseJson, true);
        if (!is_array($data) || ($data['format'] ?? '') !== 'phpx-license-v1') {
            return ['valid' => false, 'status' => 'invalid_format', 'reason' => 'Invalid license format.', 'payload' => []];
        }

        $payloadRaw = (string) ($data['payload_raw'] ?? '');
        $sigRaw = base64_decode((string) ($data['signature'] ?? ''), true);
        $publicKey = base64_decode((string) ($keyProfile['license_signing']['public'] ?? ''), true);

        if ($payloadRaw === '' || $sigRaw === false || $publicKey === false) {
            return ['valid' => false, 'status' => 'invalid_signature', 'reason' => 'Missing signature or key material.', 'payload' => []];
        }

        if (!$this->crypto->verify($payloadRaw, $sigRaw, $publicKey)) {
            return ['valid' => false, 'status' => 'invalid_signature', 'reason' => 'License signature verification failed.', 'payload' => []];
        }

        $payload = json_decode((string) base64_decode($payloadRaw, true), true);
        if (!is_array($payload)) {
            return ['valid' => false, 'status' => 'corrupt_payload', 'reason' => 'Cannot decode signed payload.', 'payload' => []];
        }

        // Domain binding check
        $domains = $payload['domains'] ?? [];
        if ($currentDomain !== null && is_array($domains) && $domains !== []) {
            if (!$this->matchesDomain($currentDomain, $domains)) {
                return [
                    'valid' => false,
                    'status' => 'domain_mismatch',
                    'reason' => "Domain '{$currentDomain}' is not authorized by this license.",
                    'payload' => $payload,
                ];
            }
        }

        // Expiration + grace period check
        $expiresAt = (int) ($payload['expires_at'] ?? 0);
        $graceDays = (int) ($payload['grace_days'] ?? 0);
        if ($expiresAt > 0 && $now > $expiresAt) {
            $graceEnd = $expiresAt + ($graceDays * 86400);
            if ($now <= $graceEnd) {
                return [
                    'valid' => true,
                    'status' => 'grace_period',
                    'reason' => 'License expired; currently within grace period.',
                    'payload' => $payload,
                ];
            }
            return [
                'valid' => false,
                'status' => 'expired',
                'reason' => 'License expired on ' . gmdate('c', $expiresAt),
                'payload' => $payload,
            ];
        }

        return [
            'valid' => true,
            'status' => 'active',
            'reason' => null,
            'payload' => $payload,
        ];
    }

    /**
     * @param list<string> $allowedDomains
     */
    private function matchesDomain(string $domain, array $allowedDomains): bool
    {
        $domain = strtolower(trim($domain));
        foreach ($allowedDomains as $pattern) {
            $pattern = strtolower(trim($pattern));
            if ($pattern === $domain) {
                return true;
            }
            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1); // ".example.com"
                if (str_ends_with($domain, $suffix) && strlen($domain) > strlen($suffix)) {
                    return true;
                }
            }
        }
        return false;
    }
}
