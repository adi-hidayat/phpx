<?php

declare(strict_types=1);

namespace Phpx\Tests;

use Phpx\Crypto\CryptoEngine;
use Phpx\Crypto\KeyManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CryptoEngineTest extends TestCase
{
    public function testEncryptDecryptAndTamperDetection(): void
    {
        $crypto = new CryptoEngine();
        $master = $crypto->generateMasterKey();
        $fileId = random_bytes(16);
        $dek = $crypto->deriveFileKey($master, $fileId);
        $aad = 'PHPX-HEADER-AAD';
        $plain = "<?php echo 'Hello PHPX';";

        $enc = $crypto->encrypt($plain, $dek, $aad);
        $dec = $crypto->decrypt($enc['ciphertext'], $enc['nonce'], $dek, $aad);
        $this->assertSame($plain, $dec);

        // Tampering ciphertext must fail
        $tampered = $enc['ciphertext'];
        $tampered[0] = chr(ord($tampered[0]) ^ 0xFF);
        $this->expectException(RuntimeException::class);
        $crypto->decrypt($tampered, $enc['nonce'], $dek, $aad);
    }

    public function testEd25519SignAndVerify(): void
    {
        $crypto = new CryptoEngine();
        $kp = $crypto->generateSigningKeyPair();
        $msg = 'package-payload';
        $sig = $crypto->sign($msg, $kp['secret']);

        $this->assertTrue($crypto->verify($msg, $sig, $kp['public']));
        $this->assertFalse($crypto->verify($msg . 'x', $sig, $kp['public']));
    }

    public function testKeyManagerLifecycle(): void
    {
        $tmpDir = sys_get_temp_dir() . '/phpx-keys-' . bin2hex(random_bytes(4));
        $km = new KeyManager($tmpDir);

        $profile = $km->create('test-key', 'Unit test key');
        $this->assertSame('test-key', $profile['name']);
        $this->assertSame(32, strlen($profile['key_id']));

        $list = $km->list();
        $this->assertCount(1, $list);

        $export = $km->exportLoaderConfig('test-key');
        $this->assertStringContainsString('phpx.master_key=', $export['ini']);
        $this->assertStringContainsString('phpx.public_key=', $export['ini']);

        $km->delete('test-key');
        $this->assertCount(0, $km->list());
        @rmdir($tmpDir);
    }
}
