<?php

declare(strict_types=1);

namespace Phpx\Config;

/**
 * Defines per-file and per-directory protection modes:
 *   encrypt | obfuscate | preserve | exclude
 */
final class ProtectionPolicy
{
    public const MODE_ENCRYPT = 'encrypt';
    public const MODE_OBFUSCATE = 'obfuscate';
    public const MODE_PRESERVE = 'preserve';
    public const MODE_EXCLUDE = 'exclude';

    public const VALID_MODES = [
        self::MODE_ENCRYPT,
        self::MODE_OBFUSCATE,
        self::MODE_PRESERVE,
        self::MODE_EXCLUDE,
    ];

    /**
     * @param array<string, string> $directoryRules Relative dir prefix => mode
     * @param array<string, string> $fileOverrides  Relative file path => mode
     */
    public function __construct(
        public string $defaultMode = self::MODE_ENCRYPT,
        public array $directoryRules = [],
        public array $fileOverrides = [],
    ) {
    }

    public static function forFramework(string $framework): self
    {
        return match ($framework) {
            'laravel', 'filament', 'livewire' => new self(
                defaultMode: self::MODE_PRESERVE,
                directoryRules: [
                    'app' => self::MODE_ENCRYPT,
                    'src' => self::MODE_ENCRYPT,
                    'routes' => self::MODE_PRESERVE,
                    'config' => self::MODE_PRESERVE,
                    'database' => self::MODE_PRESERVE,
                    'resources' => self::MODE_PRESERVE,
                    'public' => self::MODE_PRESERVE,
                    'bootstrap' => self::MODE_PRESERVE,
                    'vendor' => self::MODE_PRESERVE,
                    'tests' => self::MODE_EXCLUDE,
                    'storage/framework' => self::MODE_EXCLUDE,
                    'storage/logs' => self::MODE_EXCLUDE,
                ],
                fileOverrides: [
                    'artisan' => self::MODE_PRESERVE,
                ],
            ),
            'codeigniter3' => new self(
                defaultMode: self::MODE_PRESERVE,
                directoryRules: [
                    'application/controllers' => self::MODE_ENCRYPT,
                    'application/models' => self::MODE_ENCRYPT,
                    'application/libraries' => self::MODE_ENCRYPT,
                    'application/helpers' => self::MODE_ENCRYPT,
                    'application/config' => self::MODE_PRESERVE,
                    'system' => self::MODE_PRESERVE,
                ],
            ),
            'codeigniter4' => new self(
                defaultMode: self::MODE_PRESERVE,
                directoryRules: [
                    'app/Controllers' => self::MODE_ENCRYPT,
                    'app/Models' => self::MODE_ENCRYPT,
                    'app/Libraries' => self::MODE_ENCRYPT,
                    'app/Services' => self::MODE_ENCRYPT,
                    'app/Config' => self::MODE_PRESERVE,
                    'vendor' => self::MODE_PRESERVE,
                    'tests' => self::MODE_EXCLUDE,
                ],
            ),
            default => new self(
                defaultMode: self::MODE_ENCRYPT,
                directoryRules: [
                    'vendor' => self::MODE_PRESERVE,
                    'tests' => self::MODE_EXCLUDE,
                ],
            ),
        };
    }

    public function resolveMode(string $relativePath): string
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');

        if (isset($this->fileOverrides[$normalized])) {
            return $this->fileOverrides[$normalized];
        }

        // Longest matching directory prefix wins
        $bestMatchLen = -1;
        $bestMode = $this->defaultMode;

        foreach ($this->directoryRules as $dir => $mode) {
            $dir = trim(str_replace('\\', '/', $dir), '/');
            if ($dir === '') {
                continue;
            }
            if ($normalized === $dir || str_starts_with($normalized, $dir . '/')) {
                $len = strlen($dir);
                if ($len > $bestMatchLen) {
                    $bestMatchLen = $len;
                    $bestMode = $mode;
                }
            }
        }

        return $bestMode;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            defaultMode: (string) ($data['default_mode'] ?? self::MODE_ENCRYPT),
            directoryRules: is_array($data['directory_rules'] ?? null) ? $data['directory_rules'] : [],
            fileOverrides: is_array($data['file_overrides'] ?? null) ? $data['file_overrides'] : [],
        );
    }

    /**
     * @return array{default_mode: string, directory_rules: array<string, string>, file_overrides: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'default_mode' => $this->defaultMode,
            'directory_rules' => $this->directoryRules,
            'file_overrides' => $this->fileOverrides,
        ];
    }
}
