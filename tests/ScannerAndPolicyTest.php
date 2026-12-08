<?php

declare(strict_types=1);

namespace Phpx\Tests;

use Phpx\Config\ProtectionPolicy;
use Phpx\Parser\AstParser;
use Phpx\Scanner\ProjectScanner;
use Phpx\Transformer\CodeTransformer;
use PHPUnit\Framework\TestCase;

final class ScannerAndPolicyTest extends TestCase
{
    public function testLaravelPolicyAndTransformerPreservesPublicApi(): void
    {
        $policy = ProtectionPolicy::forFramework('laravel');
        $this->assertSame(ProtectionPolicy::MODE_ENCRYPT, $policy->resolveMode('app/Services/BillingService.php'));
        $this->assertSame(ProtectionPolicy::MODE_PRESERVE, $policy->resolveMode('public/index.php'));
        $this->assertSame(ProtectionPolicy::MODE_PRESERVE, $policy->resolveMode('routes/web.php'));
        $this->assertSame(ProtectionPolicy::MODE_EXCLUDE, $policy->resolveMode('tests/Feature/ExampleTest.php'));

        $code = <<<'PHP'
        <?php
        namespace App\Services;

        class Calculator
        {
            /** Docblock */
            public function add(int $firstNumber, int $secondNumber): int
            {
                $tempResult = $firstNumber + $secondNumber;
                return $tempResult;
            }
        }
        PHP;

        $transformer = new CodeTransformer();
        $transformed = $transformer->transform($code, true);

        $this->assertStringNotContainsString('Docblock', $transformed);
        $this->assertStringContainsString('public function add(int $firstNumber, int $secondNumber)', $transformed);
        $this->assertStringNotContainsString('$tempResult', $transformed);

        $ast = (new AstParser())->parseSource($transformed);
        $this->assertTrue($ast['valid']);
        $this->assertSame(['Calculator'], $ast['classes']);
    }

    public function testProjectScannerDetectsNativeAndLaravel(): void
    {
        $base = sys_get_temp_dir() . '/phpx-scan-' . bin2hex(random_bytes(4));
        mkdir($base . '/app', 0755, true);
        file_put_contents($base . '/composer.json', json_encode(['require' => ['laravel/framework' => '^11.0']]));
        file_put_contents($base . '/app/Test.php', "<?php\nclass Test {}\n");

        $scan = (new ProjectScanner())->scan($base);
        $this->assertSame('laravel', $scan['framework']);
        $this->assertCount(1, $scan['php_files']);

        @unlink($base . '/app/Test.php');
        @unlink($base . '/composer.json');
        @rmdir($base . '/app');
        @rmdir($base);
    }
}
