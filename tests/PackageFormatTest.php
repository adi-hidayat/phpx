<?php

declare(strict_types=1);

namespace Phpx\Tests;

use Phpx\Crypto\KeyManager;
use Phpx\Package\PackageReader;
use Phpx\Package\PackageWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PackageFormatTest extends TestCase
{
    public function testEncodeInspectVerifyAndDecrypt(): void
    {
        $tmpDir = sys_get_temp_dir() . '/phpx-pkg-' . bin2hex(random_bytes(4));
        $km = new KeyManager($tmpDir);
        $profile = $km->create('pkg-key');

        $writer = new PackageWriter();
        $reader = new PackageReader();

        $src = "<?php\nreturn 42;\n";
        $encoded = $writer->encodeSource($src, $profile, 'app/test.php');

        $this->assertTrue($reader->isPhpxPayload($encoded));
        $parsed = $reader->parse($encoded);
        $this->assertTrue($parsed['has_stub']);
        $this->assertSame(1, $parsed['version']);
        $this->assertSame($profile['key_id'], $parsed['key_id']);
        $this->assertTrue($reader->verifySignature($encoded, $profile));

        $decrypted = $reader->verifyAndDecrypt($encoded, $profile);
        $this->assertSame($src, $decrypted);

        // Tamper last byte of ciphertext before signature
        $tampered = $encoded;
        $pos = strlen($tampered) - 70;
        $tampered[$pos] = chr(ord($tampered[$pos]) ^ 0x01);

        $this->expectException(RuntimeException::class);
        $reader->verifyAndDecrypt($tampered, $profile);
    }
}
