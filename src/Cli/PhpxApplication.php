<?php

declare(strict_types=1);

namespace Phpx\Cli;

use Phpx\Analyzer\AiAnalyzer;
use Phpx\Config\ProtectionPolicy;
use Phpx\Crypto\KeyManager;
use Phpx\Encoder\BuildValidator;
use Phpx\Encoder\EncoderPipeline;
use Phpx\License\LicenseManager;
use Phpx\Scanner\ProjectScanner;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * PHPX CLI Application.
 */
final class PhpxApplication extends Application
{
    public function __construct()
    {
        parent::__construct('PHPX Encoder & Protection CLI', '1.0.0');
        $this->add($this->makeKeygenCommand());
        $this->add($this->makeAnalyzeCommand());
        $this->add($this->makePlanCommand());
        $this->add($this->makeEncodeCommand());
        $this->add($this->makeVerifyCommand());
        $this->add($this->makeInspectCommand());
        $this->add($this->makeLicenseCreateCommand());
        $this->add($this->makeLicenseCheckCommand());
    }

    private function makeKeygenCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('keygen')
                    ->setDescription('Generate a new encryption & signing key profile')
                    ->addArgument('name', InputArgument::REQUIRED, 'Key profile name')
                    ->addOption('description', 'd', InputOption::VALUE_OPTIONAL, 'Profile description', '')
                    ->addOption('json', null, InputOption::VALUE_NONE, 'Output JSON');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $km = new KeyManager();
                $profile = $km->create((string) $input->getArgument('name'), (string) $input->getOption('description'));
                $loader = $km->exportLoaderConfig($profile['name']);

                if ($input->getOption('json')) {
                    $output->writeln(json_encode(['profile' => $profile['name'], 'key_id' => $profile['key_id'], 'loader_ini' => $loader['ini']], JSON_PRETTY_PRINT));
                } else {
                    $output->writeln("<info>Key profile '{$profile['name']}' created.</info>");
                    $output->writeln("Key ID: {$profile['key_id']}");
                    $output->writeln("\nRuntime php.ini snippet:\n" . $loader['ini']);
                }
                return Command::SUCCESS;
            }
        };
    }

    private function makeAnalyzeCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('analyze')
                    ->setDescription('Scan and analyze a PHP project')
                    ->addArgument('project', InputArgument::REQUIRED, 'Path to PHP project')
                    ->addOption('json', null, InputOption::VALUE_NONE, 'Output JSON');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $scanner = new ProjectScanner();
                $scan = $scanner->scan((string) $input->getArgument('project'));
                $analysis = (new AiAnalyzer())->analyze($scan);

                if ($input->getOption('json')) {
                    $out = $analysis;
                    $out['policy'] = $analysis['policy']->toArray();
                    $out['php_files_count'] = count($scan['php_files']);
                    $output->writeln(json_encode($out, JSON_PRETTY_PRINT));
                } else {
                    $output->writeln("<info>Framework:</info> {$scan['framework']}");
                    $output->writeln('<info>PHP Files:</info> ' . count($scan['php_files']));
                    $output->writeln('<info>Reflection Files:</info> ' . count($analysis['reflection_files']));
                    $output->writeln('<info>Syntax Errors:</info> ' . count($analysis['syntax_errors']));
                }
                return Command::SUCCESS;
            }
        };
    }

    private function makePlanCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('plan')
                    ->setDescription('Generate a protection policy plan for a project')
                    ->addArgument('project', InputArgument::REQUIRED, 'Path to PHP project')
                    ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Write plan JSON to file');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $scan = (new ProjectScanner())->scan((string) $input->getArgument('project'));
                $analysis = (new AiAnalyzer())->analyze($scan);
                $json = json_encode([
                    'framework' => $scan['framework'],
                    'policy' => $analysis['policy']->toArray(),
                    'recommendations' => $analysis['recommendations'],
                ], JSON_PRETTY_PRINT);

                $outFile = $input->getOption('output');
                if (is_string($outFile) && $outFile !== '') {
                    file_put_contents($outFile, $json);
                    $output->writeln("<info>Protection plan saved to {$outFile}</info>");
                } else {
                    $output->writeln((string) $json);
                }
                return Command::SUCCESS;
            }
        };
    }

    private function makeEncodeCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('encode')
                    ->setDescription('Encode and protect a PHP project')
                    ->addArgument('project', InputArgument::REQUIRED, 'Target PHP project directory')
                    ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Output directory', './dist')
                    ->addOption('key', 'k', InputOption::VALUE_REQUIRED, 'Key profile name')
                    ->addOption('strategy', 's', InputOption::VALUE_REQUIRED, 'Distribution strategy (native, pure_php, hybrid)', 'native')
                    ->addOption('require-license', null, InputOption::VALUE_NONE, 'Require offline license at runtime')
                    ->addOption('no-obfuscate', null, InputOption::VALUE_NONE, 'Skip code obfuscation before encryption')
                    ->addOption('json', null, InputOption::VALUE_NONE, 'Output JSON');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $keyName = (string) $input->getOption('key');
                if ($keyName === '') {
                    $output->writeln('<error>--key=<profile> is required.</error>');
                    return Command::FAILURE;
                }

                $km = new KeyManager();
                $profile = $km->get($keyName);
                $pipeline = new EncoderPipeline();

                $report = $pipeline->encode(
                    (string) $input->getArgument('project'),
                    (string) $input->getOption('output'),
                    $profile,
                    null,
                    [
                        'distribution_strategy' => (string) $input->getOption('strategy'),
                        'require_license' => (bool) $input->getOption('require-license'),
                        'obfuscate_before_encrypt' => !$input->getOption('no-obfuscate'),
                    ]
                );

                if ($input->getOption('json')) {
                    $output->writeln(json_encode($report, JSON_PRETTY_PRINT));
                } else {
                    $s = $report['stats'];
                    $output->writeln("<info>PHPX Build Complete</info> ({$report['framework']})");
                    $output->writeln("Output:    {$report['output']}");
                    $output->writeln("Encrypted: {$s['encrypted']} | Obfuscated: {$s['obfuscated']} | Preserved: {$s['preserved']} | Excluded: {$s['excluded']}");
                    $output->writeln('Validation: ' . ($report['validation']['valid'] ? '<info>PASSED</info>' : '<error>FAILED</error>'));
                }

                return $report['success'] ? Command::SUCCESS : Command::FAILURE;
            }
        };
    }

    private function makeVerifyCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('verify')
                    ->setDescription('Verify all PHPX packages in a build directory')
                    ->addArgument('dist', InputArgument::REQUIRED, 'Build output directory')
                    ->addOption('json', null, InputOption::VALUE_NONE, 'Output JSON');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $res = (new BuildValidator())->validateDirectory((string) $input->getArgument('dist'));
                if ($input->getOption('json')) {
                    $output->writeln(json_encode($res, JSON_PRETTY_PRINT));
                } else {
                    $output->writeln("Protected files: {$res['total_protected']} | Verified: {$res['verified']} | Failed: {$res['failed']}");
                    foreach ($res['errors'] as $err) {
                        $output->writeln("<error> - {$err['path']}: {$err['error']}</error>");
                    }
                }
                return $res['valid'] ? Command::SUCCESS : Command::FAILURE;
            }
        };
    }

    private function makeInspectCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('inspect')
                    ->setDescription('Inspect a PHPX-protected file')
                    ->addArgument('file', InputArgument::REQUIRED, 'File path');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $info = (new BuildValidator())->inspectFile((string) $input->getArgument('file'));
                $output->writeln((string) json_encode($info, JSON_PRETTY_PRINT));
                return Command::SUCCESS;
            }
        };
    }

    private function makeLicenseCreateCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('license:create')
                    ->setDescription('Create a signed offline license file (.lic)')
                    ->addOption('key', 'k', InputOption::VALUE_REQUIRED, 'Key profile name')
                    ->addOption('customer', 'c', InputOption::VALUE_OPTIONAL, 'Customer name', 'Internal')
                    ->addOption('domains', 'd', InputOption::VALUE_OPTIONAL, 'Comma-separated domains', '')
                    ->addOption('expires', 'e', InputOption::VALUE_OPTIONAL, 'Expiration date (e.g. +1 year or 2027-12-31)', '')
                    ->addOption('grace', 'g', InputOption::VALUE_OPTIONAL, 'Grace days', '0')
                    ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Output .lic file path', './license.lic');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $profile = (new KeyManager())->get((string) $input->getOption('key'));
                $domains = array_filter(explode(',', (string) $input->getOption('domains')));
                $lic = (new LicenseManager())->create($profile, [
                    'customer' => (string) $input->getOption('customer'),
                    'domains' => $domains,
                    'expires_at' => (string) $input->getOption('expires') ?: null,
                    'grace_days' => (int) $input->getOption('grace'),
                ]);
                $out = (string) $input->getOption('output');
                file_put_contents($out, $lic);
                $output->writeln("<info>License created at {$out}</info>");
                return Command::SUCCESS;
            }
        };
    }

    private function makeLicenseCheckCommand(): Command
    {
        return new class extends Command {
            protected function configure(): void
            {
                $this->setName('license:check')
                    ->setDescription('Verify an offline license file')
                    ->addArgument('license', InputArgument::REQUIRED, 'Path to .lic file')
                    ->addOption('key', 'k', InputOption::VALUE_REQUIRED, 'Key profile name')
                    ->addOption('domain', 'd', InputOption::VALUE_OPTIONAL, 'Domain to validate against');
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $licContent = (string) file_get_contents((string) $input->getArgument('license'));
                $data = json_decode($licContent, true);
                $km = new KeyManager();
                $keyName = $input->getOption('key');
                $profile = is_string($keyName) && $keyName !== ''
                    ? $km->get($keyName)
                    : $km->findByKeyId((string) ($data['payload']['key_id'] ?? ''));

                if ($profile === null) {
                    $output->writeln('<error>Matching key profile not found.</error>');
                    return Command::FAILURE;
                }

                $res = (new LicenseManager())->verify($licContent, $profile, $input->getOption('domain'));
                $output->writeln((string) json_encode($res, JSON_PRETTY_PRINT));
                return $res['valid'] ? Command::SUCCESS : Command::FAILURE;
            }
        };
    }
}
