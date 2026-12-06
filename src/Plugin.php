<?php

declare(strict_types=1);

namespace BeSmartAndPro\PhpQualityConfig;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginInterface;
use Composer\Script\ScriptEvents;
use Composer\Util\Filesystem;
use InvalidArgumentException;
use RuntimeException;

final class Plugin implements PluginInterface, EventSubscriberInterface
{
    private const string PACKAGE = 'besmartand-pro/php-quality-config';
    private const array PHPCS_CONFIGS = ['.phpcs.xml', 'phpcs.xml', '.phpcs.xml.dist', 'phpcs.xml.dist'];
    private const array PHPSTAN_CONFIGS = ['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'];

    private Composer $composer;
    private IOInterface $io;

    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->composer = $composer;
        $this->io = $io;
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
    }

    /** @return array<string, string|array{string, int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            PackageEvents::POST_PACKAGE_INSTALL => 'onPackageInstalled',
            PackageEvents::POST_PACKAGE_UPDATE => 'onPackageInstalled',
            // Let Flex apply recipes before removing their Git ignore entries.
            ScriptEvents::POST_INSTALL_CMD => ['installConfiguration', -10],
            ScriptEvents::POST_UPDATE_CMD => ['installConfiguration', -10],
        ];
    }

    public function onPackageInstalled(PackageEvent $event): void
    {
        $operation = $event->getOperation();

        if ($operation instanceof UpdateOperation) {
            $package = $operation->getTargetPackage();
        } elseif ($operation instanceof InstallOperation) {
            $package = $operation->getPackage();
        } else {
            return;
        }

        if ($package->getName() === self::PACKAGE) {
            $this->installConfiguration();
        }
    }

    public function installConfiguration(): void
    {
        $package = $this->composer->getRepositoryManager()->getLocalRepository()->findPackage(self::PACKAGE, '*');

        if ($package === null) {
            return;
        }

        $root = getcwd();

        if ($root === false) {
            throw new RuntimeException('Cannot determine the project directory.');
        }

        $this->unignoreConfigurations($root);

        $needsPhpcs = !$this->hasConfiguration($root, self::PHPCS_CONFIGS);
        $needsPhpstan = !$this->hasConfiguration($root, self::PHPSTAN_CONFIGS);

        if (!$needsPhpcs && !$needsPhpstan) {
            return;
        }

        $packagePath = $this->composer->getInstallationManager()->getInstallPath($package);

        if ($packagePath === null) {
            return;
        }

        $relativePath = new Filesystem()->findShortestPath($root, $packagePath, true);
        $paths = $this->getPaths($root);

        if ($paths === []) {
            $this->io->writeError('<warning>php-quality-config: no src/ or tests/ directory; set extra.php-quality-config.paths and run composer install.</warning>');

            return;
        }

        $rule = htmlspecialchars($relativePath . '/phpcs/phpcs.xml', ENT_QUOTES | ENT_XML1, 'UTF-8');
        $xml = "<?xml version=\"1.0\"?>\n<ruleset name=\"Project\">\n    <rule ref=\"{$rule}\"/>\n";

        foreach ($paths as $path) {
            $xml .= '    <file>' . htmlspecialchars($path, ENT_QUOTES | ENT_XML1, 'UTF-8') . "</file>\n";
        }

        $xml .= "</ruleset>\n";
        $neon = "includes:\n    - " . json_encode($relativePath . '/phpstan/base.neon', JSON_THROW_ON_ERROR) . "\n\nparameters:\n    paths:\n";

        foreach ($paths as $path) {
            $neon .= '        - ' . json_encode($path, JSON_THROW_ON_ERROR) . "\n";
        }

        if ($needsPhpcs) {
            $this->createConfiguration($root, 'phpcs.xml', $xml);
        }

        if ($needsPhpstan) {
            $this->createConfiguration($root, 'phpstan.neon', $neon);
        }
    }

    private function unignoreConfigurations(string $root): void
    {
        $file = $root . '/.gitignore';

        if (!is_file($file)) {
            return;
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            throw new RuntimeException('Cannot read ' . $file . '.');
        }

        $updated = preg_replace('~^/?(?:phpcs\.xml|phpstan\.neon) *(?:\r?\n|\z)~m', '', $contents);

        if ($updated === $contents) {
            return;
        }

        if ($updated === null || file_put_contents($file, $updated) !== strlen($updated)) {
            throw new RuntimeException('Cannot update ' . $file . '.');
        }

        $this->io->writeError('<info>php-quality-config: removed PHPCS and PHPStan config entries from .gitignore; commit this file.</info>');
    }

    /** @return list<string> */
    private function getPaths(string $root): array
    {
        $options = $this->composer->getPackage()->getExtra()['php-quality-config'] ?? [];

        if (!is_array($options)) {
            throw new InvalidArgumentException('extra.php-quality-config must be an object.');
        }

        $paths = $options['paths'] ?? array_values(array_filter(['src', 'tests'], static fn (string $path): bool => is_dir($root . '/' . $path)));

        if (!is_array($paths) || !array_is_list($paths) || (isset($options['paths']) && $paths === [])) {
            throw new InvalidArgumentException('Set extra.php-quality-config.paths to a non-empty list of project directories.');
        }

        foreach ($paths as $path) {
            if (!is_string($path) || $path === '' || str_starts_with($path, '/') || preg_match('~(^|[/\\\\])\.\.([/\\\\]|$)~', $path) === 1 || !is_dir($root . '/' . $path)) {
                throw new InvalidArgumentException('Each extra.php-quality-config.paths entry must be an existing directory relative to the project root.');
            }
        }

        return $paths;
    }

    /** @param list<string> $candidates */
    private function hasConfiguration(string $root, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            if (file_exists($root . '/' . $candidate) || is_link($root . '/' . $candidate)) {
                $this->io->writeError('<info>php-quality-config: keeping ' . $candidate . '; check that it includes the shared rules and project paths.</info>');

                return true;
            }
        }

        return false;
    }

    private function createConfiguration(string $root, string $filename, string $contents): void
    {
        $handle = fopen($root . '/' . $filename, 'x');

        if ($handle === false) {
            throw new RuntimeException('Cannot create ' . $filename . '.');
        }

        try {
            if (fwrite($handle, $contents) !== strlen($contents)) {
                throw new RuntimeException('Cannot write ' . $filename . '.');
            }
        } finally {
            fclose($handle);
        }

        $this->io->writeError('<info>php-quality-config: created ' . $filename . '; commit this file.</info>');
    }
}
