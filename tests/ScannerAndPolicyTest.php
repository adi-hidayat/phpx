<?php

declare(strict_types=1);

namespace Phpx\Tests;

use Phpx\Config\ProtectionPolicy;
use Phpx\Parser\AstParser;
use Phpx\Scanner\GitignoreMatcher;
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

    public function testGitignoreMatcherHandlesCommonAndNestedPatterns(): void
    {
        $matcher = new GitignoreMatcher();
        $matcher->addRulesFromString(<<<'GITIGNORE'
        # Comment
        /vendor/
        *.log
        !important.log
        .env
        public/build/
        **/temp/*.php
        cache/
        GITIGNORE);

        // Nested .gitignore like Laravel's storage/logs/.gitignore
        $matcher->addRulesFromString("*\n!.gitignore\n", 'storage/logs');

        $this->assertTrue($matcher->isIgnored('vendor', true));
        $this->assertTrue($matcher->isIgnored('vendor/autoload.php', false));
        $this->assertFalse($matcher->isIgnored('app/vendor/Helper.php', false));

        $this->assertTrue($matcher->isIgnored('app.log', false));
        $this->assertTrue($matcher->isIgnored('storage/app.log', false));
        $this->assertFalse($matcher->isIgnored('important.log', false));

        $this->assertTrue($matcher->isIgnored('.env', false));
        $this->assertTrue($matcher->isIgnored('sub/.env', false));

        $this->assertTrue($matcher->isIgnored('public/build', true));
        $this->assertTrue($matcher->isIgnored('public/build/app.js', false));

        $this->assertTrue($matcher->isIgnored('temp/foo.php', false));
        $this->assertTrue($matcher->isIgnored('a/b/temp/foo.php', false));

        // cache/ is dir-only, so a file named 'cache' is not ignored, while dir 'cache' is
        $this->assertFalse($matcher->isIgnored('cache', false));
        $this->assertTrue($matcher->isIgnored('cache', true));

        // Nested .gitignore
        $this->assertTrue($matcher->isIgnored('storage/logs/laravel.log', false));
        $this->assertFalse($matcher->isIgnored('storage/logs/.gitignore', false));
    }

    public function testProjectScannerSkipsGitignoredFiles(): void
    {
        $base = sys_get_temp_dir() . '/phpx-gitignore-scan-' . bin2hex(random_bytes(4));
        mkdir($base . '/app', 0755, true);
        mkdir($base . '/vendor', 0755, true);
        mkdir($base . '/storage/logs', 0755, true);

        file_put_contents($base . '/.gitignore', "/vendor/\n.env\n*.log\n");
        file_put_contents($base . '/storage/logs/.gitignore', "*\n!.gitignore\n");
        file_put_contents($base . '/app/Service.php', "<?php\nclass Service {}\n");
        file_put_contents($base . '/vendor/autoload.php', "<?php\n");
        file_put_contents($base . '/.env', "APP_KEY=secret\n");
        file_put_contents($base . '/debug.log', "log\n");
        file_put_contents($base . '/storage/logs/laravel.log', "log\n");

        $scan = (new ProjectScanner())->scan($base);
        $phpPaths = array_column($scan['php_files'], 'path');
        $otherPaths = array_column($scan['other_files'], 'path');

        $this->assertSame(['app/Service.php'], $phpPaths);
        $this->assertNotContains('.env', $otherPaths);
        $this->assertNotContains('debug.log', $otherPaths);
        $this->assertNotContains('storage/logs/laravel.log', $otherPaths);
        $this->assertContains('.gitignore', $otherPaths);
    }
}
