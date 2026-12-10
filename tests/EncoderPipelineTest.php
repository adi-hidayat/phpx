<?php

declare(strict_types=1);

namespace Phpx\Tests;

use Phpx\Crypto\KeyManager;
use Phpx\Encoder\EncoderPipeline;
use PHPUnit\Framework\TestCase;

final class EncoderPipelineTest extends TestCase
{
    public function testEncodeNativeProjectDoesNotModifySource(): void
    {
        $base = sys_get_temp_dir() . '/phpx-enc-' . bin2hex(random_bytes(4));
        $src = $base . '/src';
        $dist = $base . '/dist';
        $keys = $base . '/keys';

        mkdir($src . '/lib', 0755, true);
        $originalCode = "<?php\nfunction greet(string \$name): string {\n    \$msg = 'Hi ' . \$name;\n    return \$msg;\n}\n";
        file_put_contents($src . '/lib/greet.php', $originalCode);
        file_put_contents($src . '/index.php', "<?php\nrequire __DIR__ . '/lib/greet.php';\necho greet('World');\n");
        file_put_contents($src . '/README.txt', "hello\n");

        $profile = (new KeyManager($keys))->create('pipe-key');
        $report = (new EncoderPipeline())->encode($src, $dist, $profile);

        $this->assertTrue($report['success']);
        $this->assertSame(2, $report['stats']['encrypted']);
        $this->assertSame(1, $report['stats']['assets_copied']);
        $this->assertTrue($report['validation']['valid']);
        $this->assertSame(2, $report['validation']['verified']);

        // Source untouched
        $this->assertSame($originalCode, file_get_contents($src . '/lib/greet.php'));
        // Output has guard stub
        $this->assertStringContainsString('PHPX Loader extension is required', (string) file_get_contents($dist . '/index.php'));
    }

    public function testEncodePurePhpAndHybridStrategiesExecuteWithoutExtension(): void
    {
        foreach (['pure_php', 'hybrid'] as $strategy) {
            $base = sys_get_temp_dir() . '/phpx-strat-' . $strategy . '-' . bin2hex(random_bytes(4));
            $src = $base . '/src';
            $dist = $base . '/dist';
            $keys = $base . '/keys';

            mkdir($src . '/lib', 0755, true);
            file_put_contents($src . '/lib/greet.php', "<?php\nfunction greet(string \$name): string {\n    return 'Hi ' . \$name;\n}\n");
            file_put_contents($src . '/index.php', "<?php\nrequire __DIR__ . '/lib/greet.php';\necho greet('World');\n");

            $profile = (new KeyManager($keys))->create('strat-key');
            $report = (new EncoderPipeline())->encode($src, $dist, $profile, null, [
                'distribution_strategy' => $strategy,
            ]);

            $this->assertTrue($report['success']);
            $this->assertSame($strategy, $report['strategy']);
            $this->assertSame('_phpx/runtime.php', $report['runtime_file']);
            $this->assertFileExists($dist . '/_phpx/runtime.php');
            $this->assertTrue($report['validation']['valid']);
            $this->assertSame(2, $report['validation']['verified']);

            $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($dist . '/index.php');
            $output = [];
            $exitCode = 0;
            exec($cmd, $output, $exitCode);

            $this->assertSame(0, $exitCode, "Execution failed for strategy {$strategy}");
            $this->assertSame('Hi World', implode("\n", $output));
        }
    }

    public function testEncodeDoesNotBuildGitignoredFilesAndDirectories(): void
    {
        $base = sys_get_temp_dir() . '/phpx-enc-gi-' . bin2hex(random_bytes(4));
        $src = $base . '/src';
        $dist = $base . '/dist';
        $keys = $base . '/keys';

        mkdir($src . '/app', 0755, true);
        mkdir($src . '/vendor/pkg', 0755, true);
        mkdir($src . '/build', 0755, true);

        file_put_contents($src . '/.gitignore', "/vendor/\nbuild/\n.env\n*.log\n");
        file_put_contents($src . '/app/Hello.php', "<?php\nfunction hello(): string { return 'ok'; }\n");
        file_put_contents($src . '/vendor/pkg/Lib.php', "<?php\nclass Lib {}\n");
        file_put_contents($src . '/build/bundle.js', "console.log('ignored');\n");
        file_put_contents($src . '/.env', "SECRET=123\n");
        file_put_contents($src . '/app.log', "ignored log\n");
        file_put_contents($src . '/README.txt', "keep me\n");

        $profile = (new KeyManager($keys))->create('gi-key');
        $report = (new EncoderPipeline())->encode($src, $dist, $profile);

        $this->assertTrue($report['success']);
        $this->assertSame(1, $report['stats']['encrypted']);
        $this->assertFileExists($dist . '/app/Hello.php');
        $this->assertFileExists($dist . '/README.txt');

        $this->assertFileDoesNotExist($dist . '/vendor/pkg/Lib.php');
        $this->assertDirectoryDoesNotExist($dist . '/vendor');
        $this->assertFileDoesNotExist($dist . '/build/bundle.js');
        $this->assertDirectoryDoesNotExist($dist . '/build');
        $this->assertFileDoesNotExist($dist . '/.env');
        $this->assertFileDoesNotExist($dist . '/app.log');
    }
}
