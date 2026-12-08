<?php

declare(strict_types=1);

namespace Phpx\Tests;

use Phpx\Crypto\KeyManager;
use Phpx\License\LicenseManager;
use PHPUnit\Framework\TestCase;

final class LicenseManagerTest extends TestCase
{
    public function testLicenseCreationAndValidation(): void
    {
        $tmpDir = sys_get_temp_dir() . '/phpx-lic-' . bin2hex(random_bytes(4));
        $profile = (new KeyManager($tmpDir))->create('lic-key');
        $lm = new LicenseManager();

        $lic = $lm->create($profile, [
            'type' => 'commercial',
            'customer' => 'Acme',
            'domains' => ['app.acme.test', '*.acme.com'],
            'expires_at' => time() + 3600,
            'grace_days' => 5,
        ]);

        $ok = $lm->verify($lic, $profile, 'app.acme.test');
        $this->assertTrue($ok['valid']);
        $this->assertSame('active', $ok['status']);

        $wild = $lm->verify($lic, $profile, 'portal.acme.com');
        $this->assertTrue($wild['valid']);

        $badDomain = $lm->verify($lic, $profile, 'evil.com');
        $this->assertFalse($badDomain['valid']);
        $this->assertSame('domain_mismatch', $badDomain['status']);

        // Grace period
        $inGrace = $lm->verify($lic, $profile, 'app.acme.test', time() + 3600 + 86400);
        $this->assertTrue($inGrace['valid']);
        $this->assertSame('grace_period', $inGrace['status']);

        // Expired past grace
        $expired = $lm->verify($lic, $profile, 'app.acme.test', time() + 3600 + (6 * 86400));
        $this->assertFalse($expired['valid']);
        $this->assertSame('expired', $expired['status']);

        // Tampered signed payload_raw must fail signature verification
        $decoded = json_decode($lic, true);
        $decoded['payload_raw'][0] = $decoded['payload_raw'][0] === 'A' ? 'B' : 'A';
        $tampered = json_encode($decoded, JSON_THROW_ON_ERROR);
        $badSig = $lm->verify($tampered, $profile, 'app.acme.test');
        $this->assertFalse($badSig['valid']);
        $this->assertSame('invalid_signature', $badSig['status']);
    }
}
