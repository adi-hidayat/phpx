<?php

declare(strict_types=1);

namespace Phpx\Package;

/**
 * PHPX v1 binary package format constants and helpers.
 *
 * Binary frame layout (72-byte fixed header + ciphertext + 64-byte Ed25519 signature):
 *   [0..3]   magic          "PHPX" (4B)
 *   [4..5]   version        uint16 BE (0x0001)
 *   [6..7]   flags          uint16 BE
 *   [8..11]  min_php        uint32 BE (e.g. 0x08030000 for 8.3.0)
 *   [12..27] key_id         16B
 *   [28..43] file_id        16B
 *   [44..67] nonce          24B (XChaCha20-Poly1305)
 *   [68..71] ciphertext_len uint32 BE
 *   [72..]   ciphertext     ciphertext_len bytes
 *   [end-64] signature      64B Ed25519 over bytes [0 .. 72 + ciphertext_len)
 */
final class PackageFormat
{
    public const MAGIC = 'PHPX';
    public const VERSION = 1;
    public const HEADER_SIZE = 72;
    public const SIGNATURE_SIZE = 64;

    public const FLAG_LICENSE_REQUIRED = 1 << 0;

    public const STRATEGY_NATIVE = 'native';
    public const STRATEGY_PURE_PHP = 'pure_php';
    public const STRATEGY_HYBRID = 'hybrid';

    public const STRATEGIES = [
        self::STRATEGY_NATIVE,
        self::STRATEGY_PURE_PHP,
        self::STRATEGY_HYBRID,
    ];

    public const PHP_STUB_PREFIX = '<?php /* PHPX v1 */';
    public const PHP_HALT_MARKER = '__halt_compiler();';

    public const PHP_STUB = "<?php /* PHPX v1 */ if (!extension_loaded('phpx')) { http_response_code(500); exit('PHPX Loader extension is required to execute this file.'); } __halt_compiler();";

    public static function buildStub(string $strategy, string $runtimeRelPath = '_phpx/runtime.php'): string
    {
        if ($strategy === self::STRATEGY_NATIVE) {
            return self::PHP_STUB;
        }

        if ($strategy !== self::STRATEGY_PURE_PHP && $strategy !== self::STRATEGY_HYBRID) {
            throw new \InvalidArgumentException("Unsupported distribution strategy: {$strategy}");
        }

        $rel = ltrim(str_replace('\\', '/', $runtimeRelPath), '/');
        $exportedRel = var_export('/' . $rel, true);

        return self::PHP_STUB_PREFIX
            . " /* {$strategy} */"
            . " require_once __DIR__ . {$exportedRel};"
            . ' return \Phpx\Runtime\PureRuntime::execute(__FILE__, __COMPILER_HALT_OFFSET__);'
            . ' ' . self::PHP_HALT_MARKER;
    }

    public static function encodePhpVersion(int $major, int $minor, int $patch = 0): int
    {
        return (($major & 0xFF) << 24) | (($minor & 0xFF) << 16) | (($patch & 0xFFFF));
    }

    public static function decodePhpVersion(int $encoded): string
    {
        $major = ($encoded >> 24) & 0xFF;
        $minor = ($encoded >> 16) & 0xFF;
        $patch = $encoded & 0xFFFF;
        return "{$major}.{$minor}.{$patch}";
    }
}
