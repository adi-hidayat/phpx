<?php

declare(strict_types=1);

namespace Phpx\Analyzer;

/**
 * Optional AI-assisted analyzer with deterministic fallback.
 * Never sends source code externally unless explicitly configured and enabled.
 */
final class AiAnalyzer
{
    public function __construct(private ?DeterministicAnalyzer $deterministic = null)
    {
        $this->deterministic ??= new DeterministicAnalyzer();
    }

    /**
     * @param array<string, mixed> $scanResult
     * @param array{provider?: string, endpoint?: string, api_key?: string, model?: string} $aiOptions
     * @return array<string, mixed>
     */
    public function analyze(array $scanResult, array $aiOptions = []): array
    {
        $base = $this->deterministic->analyze($scanResult);
        $provider = $aiOptions['provider'] ?? 'none';

        if ($provider === 'none' || $provider === '') {
            $base['ai_used'] = false;
            $base['ai_notes'] = 'Deterministic static analysis only.';
            return $base;
        }

        // Send only structural metadata (file paths & framework), never raw source code
        $summaryPayload = [
            'framework' => $scanResult['framework'] ?? 'native',
            'file_count' => count($scanResult['php_files'] ?? []),
            'sample_paths' => array_slice(
                array_map(static fn(array $f): string => $f['path'], $scanResult['php_files'] ?? []),
                0,
                50
            ),
        ];

        try {
            $notes = $this->queryProvider($provider, $summaryPayload, $aiOptions);
            $base['ai_used'] = true;
            $base['ai_notes'] = $notes;
        } catch (\Throwable $e) {
            // PRD FR-003: AI failure must not stop the encoder
            $base['ai_used'] = false;
            $base['ai_notes'] = 'AI provider unavailable (' . $e->getMessage() . '); using deterministic rules.';
        }

        return $base;
    }

    /**
     * @param array<string, mixed> $summary
     * @param array<string, mixed> $options
     */
    private function queryProvider(string $provider, array $summary, array $options): string
    {
        $prompt = 'Given this PHP project structure, briefly list which directories contain core business logic vs framework boilerplate: '
            . json_encode($summary);

        if ($provider === 'ollama') {
            $endpoint = rtrim((string) ($options['endpoint'] ?? 'http://127.0.0.1:11434'), '/') . '/api/generate';
            $model = (string) ($options['model'] ?? 'llama3.2');
            $resp = $this->httpPostJson($endpoint, [
                'model' => $model,
                'prompt' => $prompt,
                'stream' => false,
            ]);
            return (string) ($resp['response'] ?? 'No response from Ollama.');
        }

        if ($provider === 'openai') {
            $apiKey = (string) ($options['api_key'] ?? '');
            if ($apiKey === '') {
                throw new \RuntimeException('OpenAI API key not provided.');
            }
            $model = (string) ($options['model'] ?? 'gpt-4o-mini');
            $resp = $this->httpPostJson(
                'https://api.openai.com/v1/chat/completions',
                [
                    'model' => $model,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                    'max_tokens' => 300,
                ],
                ['Authorization: Bearer ' . $apiKey]
            );
            return (string) ($resp['choices'][0]['message']['content'] ?? 'No response from OpenAI.');
        }

        throw new \RuntimeException("Unsupported AI provider: {$provider}");
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $extraHeaders
     * @return array<string, mixed>
     */
    private function httpPostJson(string $url, array $body, array $extraHeaders = []): array
    {
        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => json_encode($body, JSON_THROW_ON_ERROR),
                'timeout' => 10,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new \RuntimeException('HTTP request failed.');
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
