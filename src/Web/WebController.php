<?php

declare(strict_types=1);

namespace Phpx\Web;

use Phpx\Analyzer\AiAnalyzer;
use Phpx\Config\ProtectionPolicy;
use Phpx\Crypto\KeyManager;
use Phpx\Encoder\BuildValidator;
use Phpx\Encoder\EncoderPipeline;
use Phpx\License\LicenseManager;
use Phpx\Scanner\ProjectScanner;
use RuntimeException;

/**
 * JSON API controller for the PHPX Web Interface.
 */
final class WebController
{
    public function __construct(
        private ?KeyManager $keyManager = null,
        private ?DirectoryBrowser $browser = null,
        private ?ProjectScanner $scanner = null,
        private ?AiAnalyzer $analyzer = null,
        private ?EncoderPipeline $pipeline = null,
        private ?BuildValidator $validator = null,
        private ?LicenseManager $licenseManager = null,
    ) {
        $this->keyManager ??= new KeyManager();
        $this->browser ??= new DirectoryBrowser();
        $this->scanner ??= new ProjectScanner();
        $this->analyzer ??= new AiAnalyzer();
        $this->pipeline ??= new EncoderPipeline();
        $this->validator ??= new BuildValidator();
        $this->licenseManager ??= new LicenseManager();
    }

    public function handleApi(string $uriPath, string $method): never
    {
        if ($uriPath === '/api/extensions/download' && $method === 'GET') {
            $this->downloadExtension((string) ($_GET['target'] ?? ''));
        }

        header('Content-Type: application/json; charset=utf-8');

        try {
            $body = $this->readJsonBody();

            $result = match (true) {
                $uriPath === '/api/status' && $method === 'GET' => [
                    'php_version' => PHP_VERSION,
                    'php_sapi' => PHP_SAPI,
                    'os' => PHP_OS_FAMILY . ' (' . php_uname('m') . ')',
                    'loader_loaded' => extension_loaded('phpx'),
                    'sodium_loaded' => extension_loaded('sodium'),
                    'json_loaded' => extension_loaded('json'),
                    'keys_count' => count($this->keyManager->list()),
                    'default_sites_dir' => dirname(__DIR__, 3),
                ],
                $uriPath === '/api/browse' && $method === 'GET' => $this->browser->listDirectory($_GET['path'] ?? null),
                $uriPath === '/api/mkdir' && $method === 'POST' => [
                    'path' => $this->browser->createDirectory((string) ($body['parent'] ?? ''), (string) ($body['name'] ?? '')),
                ],
                $uriPath === '/api/keys' && $method === 'GET' => ['keys' => $this->keyManager->list()],
                $uriPath === '/api/keys/create' && $method === 'POST' => [
                    'key' => $this->keyManager->create((string) ($body['name'] ?? ''), (string) ($body['description'] ?? '')),
                    'loader' => $this->keyManager->exportLoaderConfig((string) ($body['name'] ?? '')),
                ],
                $uriPath === '/api/keys/export' && $method === 'GET' => $this->keyManager->exportLoaderConfig((string) ($_GET['name'] ?? '')),
                $uriPath === '/api/keys/delete' && $method === 'POST' => $this->deleteKey((string) ($body['name'] ?? '')),
                $uriPath === '/api/scan' && $method === 'POST' => $this->scanProject($body),
                $uriPath === '/api/encode' && $method === 'POST' => $this->encodeProject($body),
                $uriPath === '/api/verify' && $method === 'POST' => $this->validator->validateDirectory((string) ($body['path'] ?? '')),
                $uriPath === '/api/inspect' && $method === 'POST' => $this->validator->inspectFile((string) ($body['path'] ?? '')),
                $uriPath === '/api/license/create' && $method === 'POST' => $this->createLicense($body),
                $uriPath === '/api/license/check' && $method === 'POST' => $this->checkLicense($body),
                $uriPath === '/api/extensions' && $method === 'GET' => $this->listExtensions(),
                default => throw new RuntimeException("Unknown endpoint: {$method} {$uriPath}"),
            };

            echo json_encode(['ok' => true, 'data' => $result], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
        }

        exit;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonBody(): array
    {
        $raw = (string) file_get_contents('php://input');
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{deleted: string}
     */
    private function deleteKey(string $name): array
    {
        $this->keyManager->delete($name);
        return ['deleted' => $name];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function scanProject(array $body): array
    {
        $path = (string) ($body['source_dir'] ?? '');
        $scan = $this->scanner->scan($path);
        $analysis = $this->analyzer->analyze($scan, [
            'provider' => (string) ($body['ai_provider'] ?? 'none'),
            'endpoint' => (string) ($body['ai_endpoint'] ?? ''),
            'model' => (string) ($body['ai_model'] ?? ''),
        ]);

        return [
            'root' => $scan['root'],
            'framework' => $scan['framework'],
            'frameworks_detected' => $scan['frameworks_detected'],
            'php_files_count' => count($scan['php_files']),
            'other_files_count' => count($scan['other_files']),
            'policy' => $analysis['policy']->toArray(),
            'recommendations' => array_slice($analysis['recommendations'], 0, 200),
            'syntax_errors' => $analysis['syntax_errors'],
            'reflection_files' => $analysis['reflection_files'],
            'ai_notes' => $analysis['ai_notes'] ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function encodeProject(array $body): array
    {
        $sourceDir = (string) ($body['source_dir'] ?? '');
        $outputDir = (string) ($body['output_dir'] ?? '');
        $keyName = (string) ($body['key_name'] ?? '');

        $profile = $this->keyManager->get($keyName);
        $policy = isset($body['policy']) && is_array($body['policy'])
            ? ProtectionPolicy::fromArray($body['policy'])
            : null;

        return $this->pipeline->encode($sourceDir, $outputDir, $profile, $policy, [
            'distribution_strategy' => (string) ($body['distribution_strategy'] ?? 'native'),
            'obfuscate_before_encrypt' => (bool) ($body['obfuscate_before_encrypt'] ?? true),
            'rename_local_vars' => (bool) ($body['rename_local_vars'] ?? true),
            'require_license' => (bool) ($body['require_license'] ?? false),
        ]);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{license: string, saved_to: ?string}
     */
    private function createLicense(array $body): array
    {
        $profile = $this->keyManager->get((string) ($body['key_name'] ?? ''));
        $domainsRaw = (string) ($body['domains'] ?? '');
        $domains = array_values(array_filter(array_map('trim', explode(',', $domainsRaw))));

        $lic = $this->licenseManager->create($profile, [
            'type' => (string) ($body['type'] ?? 'commercial'),
            'customer' => (string) ($body['customer'] ?? 'Internal'),
            'domains' => $domains,
            'expires_at' => (string) ($body['expires_at'] ?? '') ?: null,
            'grace_days' => (int) ($body['grace_days'] ?? 0),
        ]);

        $savePath = trim((string) ($body['save_path'] ?? ''));
        if ($savePath !== '') {
            $dir = dirname($savePath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($savePath, $lic);
        }

        return [
            'license' => $lic,
            'saved_to' => $savePath !== '' ? $savePath : null,
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function checkLicense(array $body): array
    {
        $content = (string) ($body['license_content'] ?? '');
        $path = trim((string) ($body['license_path'] ?? ''));
        if ($content === '' && $path !== '' && is_file($path)) {
            $content = (string) file_get_contents($path);
        }
        if ($content === '') {
            throw new RuntimeException('Provide license content or a valid file path.');
        }

        $decoded = json_decode($content, true);
        $keyName = trim((string) ($body['key_name'] ?? ''));
        $profile = $keyName !== ''
            ? $this->keyManager->get($keyName)
            : $this->keyManager->findByKeyId((string) ($decoded['payload']['key_id'] ?? ''));

        if ($profile === null) {
            throw new RuntimeException('Matching key profile not found for this license.');
        }

        $domain = trim((string) ($body['domain'] ?? '')) ?: null;
        return $this->licenseManager->verify($content, $profile, $domain);
    }

    /**
     * @return array{current_target: string, extensions: list<array<string, mixed>>}
     */
    private function listExtensions(): array
    {
        $buildRoot = dirname(__DIR__, 2) . '/ext/build';
        $currentTarget = 'php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION;
        $extensions = [];

        if (is_dir($buildRoot)) {
            $dirs = scandir($buildRoot) ?: [];
            foreach ($dirs as $dir) {
                if (!preg_match('/^php(\d)(\d+)$/', $dir, $m)) {
                    continue;
                }
                $soPath = $buildRoot . '/' . $dir . '/phpx.so';
                if (!is_file($soPath)) {
                    continue;
                }
                $extensions[] = [
                    'target' => $dir,
                    'php_version' => $m[1] . '.' . $m[2],
                    'filename' => "phpx-{$dir}.so",
                    'size_bytes' => (int) filesize($soPath),
                    'sha256' => (string) hash_file('sha256', $soPath),
                    'modified_at' => gmdate('c', (int) filemtime($soPath)),
                    'is_current_php' => $dir === $currentTarget,
                ];
            }
        }

        usort($extensions, static fn(array $a, array $b): int => strcmp((string) $b['target'], (string) $a['target']));

        return [
            'current_target' => $currentTarget,
            'extensions' => $extensions,
        ];
    }

    private function downloadExtension(string $target): never
    {
        if (!preg_match('/^php[0-9]+$/', $target)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid extension target.'], JSON_THROW_ON_ERROR);
            exit;
        }

        $soPath = dirname(__DIR__, 2) . "/ext/build/{$target}/phpx.so";
        if (!is_file($soPath)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => "Extension build not found for {$target}."], JSON_THROW_ON_ERROR);
            exit;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $downloadName = "phpx-{$target}.so";
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . (string) filesize($soPath));
        header('Cache-Control: no-store');
        readfile($soPath);
        exit;
    }
}
