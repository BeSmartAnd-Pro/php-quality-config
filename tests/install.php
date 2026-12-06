<?php

declare(strict_types=1);

// Integration test: uses real Composer installations in disposable consumers.
$package = dirname(__DIR__);
$workspace = sys_get_temp_dir() . '/php-quality-install-' . bin2hex(random_bytes(6));
mkdir($workspace, 0777, true);
$composer = getenv('COMPOSER_BINARY') ?: 'composer';

/** @phpstan-assert true $condition */
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param list<string> $command */
function run(array $command, string $directory, bool $success = true): string
{
    $stream = tmpfile();
    check(is_resource($stream), 'Cannot create output stream.');
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => $stream, 2 => $stream], $pipes, $directory);
    check(is_resource($process), 'Cannot start command.');
    fclose($pipes[0]);
    $status = proc_close($process);
    rewind($stream);
    $output = stream_get_contents($stream);
    fclose($stream);
    check(($status === 0) === $success, implode(' ', $command) . "\n" . $output);

    return $output;
}

function writeJson(string $filename, object $data): void
{
    file_put_contents($filename, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
}

/** @param list<string> $paths */
function fixture(string $directory, string $package, array $paths = ['src', 'tests'], string $vendor = 'vendor', bool $custom = false): void
{
    foreach ($paths as $path) {
        mkdir($directory . '/' . $path, 0777, true);
    }

    $config = [
        'name' => 'test/quality-consumer',
        'version' => '1.0.0',
        'repositories' => [['type' => 'path', 'url' => $package, 'options' => ['symlink' => false]]],
        'require-dev' => ['besmartand-pro/php-quality-config' => '*'],
        'minimum-stability' => 'dev',
        'prefer-stable' => true,
        'config' => [
            'vendor-dir' => $vendor,
            'allow-plugins' => [
                'besmartand-pro/php-quality-config' => true,
                'dealerdirect/phpcodesniffer-composer-installer' => true,
            ],
        ],
    ];

    if ($custom) {
        $config['extra']['php-quality-config']['paths'] = $paths;
    }

    writeJson($directory . '/composer.json', (object) $config);
    file_put_contents($directory . '/' . $paths[0] . '/Example.php', <<<'CODE'
<?php

declare(strict_types=1);

namespace Test;

final class Example
{
    public function value(): string
    {
        return 'ok';
    }
}

CODE);
}

/** @return array{string, string} */
function configurations(string $directory): array
{
    $phpcs = file_get_contents($directory . '/phpcs.xml');
    $phpstan = file_get_contents($directory . '/phpstan.neon');
    check(is_string($phpcs) && is_string($phpstan), 'Missing generated configuration.');

    return [$phpcs, $phpstan];
}

function checkNoConfigurations(string $directory, string $message): void
{
    check(!file_exists($directory . '/phpcs.xml') && !file_exists($directory . '/phpstan.neon'), $message);
}

try {
    $default = $workspace . '/default';
    fixture($default, $package);
    $gitignore = $default . '/.gitignore';
    $retainedRules = "/vendor/\r\n# phpstan.neon\r\n/fixtures/phpcs.xml\r\nphpstan.neon.dist\r\n!phpcs.xml\r\n";
    file_put_contents($gitignore, "/phpcs.xml\r\n" . $retainedRules . 'phpstan.neon');
    run([$composer, 'update', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(file_get_contents($gitignore) === $retainedRules, 'Fresh installation did not remove only the intended Git ignore entries.');
    file_put_contents($gitignore, $retainedRules . "phpcs.xml \r\n/phpstan.neon\r\n");
    run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(file_get_contents($gitignore) === $retainedRules, 'Install with existing configs did not clean up renewed Git ignore entries.');
    echo "PASS Git ignore entries removed on fresh and repeated installs\n";
    $original = configurations($default);
    check(!file_exists($default . '/phpcs.xml.dist') && !file_exists($default . '/phpstan.neon.dist'), 'Fresh install created .dist files.');
    check(str_contains($original[0], '<file>tests</file>'), 'PHPCS must cover tests.');
    check(str_contains($original[1], '"tests"'), 'PHPStan must cover tests.');
    run([PHP_BINARY, 'vendor/bin/phpcs'], $default);
    run([PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress'], $default);
    echo "PASS fresh installation with --no-scripts and automatic PHPCS/PHPStan discovery\n";

    file_put_contents($default . '/tests/Failure.php', <<<'CODE'
<?php

declare(strict_types=1);

namespace Test;

function wrongReturn(): string
{
    return 123;
}

CODE);
    $output = run([PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress'], $default, false);
    check(str_contains($output, 'Failure.php') && str_contains($output, 'should return string'), $output);
    file_put_contents($default . '/tests/Failure.php', <<<'CODE'
<?php

declare(strict_types=1);

namespace Test;

function looseEquality(int $value): bool
{
    return $value == 1;
}

CODE);
    $output = run([PHP_BINARY, 'vendor/bin/phpcs', '-s'], $default, false);
    check(str_contains($output, 'SlevomatCodingStandard.Operators.DisallowEqualOperators'), $output);
    unlink($default . '/tests/Failure.php');
    echo "PASS shared rules detect violations in tests/ for both tools\n";

    foreach (['.phpcs.xml', 'phpcs.xml', '.phpcs.xml.dist', 'phpcs.xml.dist'] as $name) {
        rename($default . '/phpcs.xml', $default . '/original-phpcs.xml');
        file_put_contents($default . '/' . $name, '<ruleset name="Keep my config"/>' . "\n");
        $before = file_get_contents($default . '/' . $name);
        run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
        check(file_get_contents($default . '/' . $name) === $before, 'Existing PHPCS config changed.');
        check($name === 'phpcs.xml' || !file_exists($default . '/phpcs.xml'), 'Shadow PHPCS config created.');
        unlink($default . '/' . $name);
        rename($default . '/original-phpcs.xml', $default . '/phpcs.xml');
    }

    foreach (['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'] as $name) {
        rename($default . '/phpstan.neon', $default . '/original-phpstan.neon');
        file_put_contents($default . '/' . $name, "parameters:\n    level: 8\n");
        $before = file_get_contents($default . '/' . $name);
        run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
        check(file_get_contents($default . '/' . $name) === $before, 'Existing PHPStan config changed.');
        check($name === 'phpstan.neon' || !file_exists($default . '/phpstan.neon'), 'Shadow PHPStan config created.');
        unlink($default . '/' . $name);
        rename($default . '/original-phpstan.neon', $default . '/phpstan.neon');
    }

    unlink($default . '/phpcs.xml');
    unlink($default . '/phpstan.neon');
    run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(configurations($default) === $original, 'No-op install did not recreate missing files.');
    echo "PASS all existing config names preserved and missing files restored by no-op --no-scripts install\n";

    $production = $workspace . '/production';
    mkdir($production);
    copy($default . '/composer.json', $production . '/composer.json');
    copy($default . '/composer.lock', $production . '/composer.lock');
    run([$composer, 'install', '--no-dev', '--no-interaction', '--no-progress', '--no-scripts'], $production);
    checkNoConfigurations($production, '--no-dev created configuration.');

    unlink($default . '/phpcs.xml');
    unlink($default . '/phpstan.neon');
    run([$composer, 'install', '--no-plugins', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    checkNoConfigurations($default, '--no-plugins created configuration.');
    run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(configurations($default) === $original, 'Re-enabling plugin did not restore configuration.');
    echo "PASS fresh --no-dev and disabled plugins do not generate configuration\n";

    unlink($default . '/phpcs.xml');
    unlink($default . '/phpstan.neon');
    rename($default . '/src', $default . '/application');
    rename($default . '/tests', $default . '/spec');
    $output = run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(str_contains($output, 'set extra.php-quality-config.paths'), $output);
    checkNoConfigurations($default, 'Unknown layout generated an arbitrary scope.');
    rename($default . '/application', $default . '/src');
    rename($default . '/spec', $default . '/tests');
    run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(configurations($default) === $original, 'No-op install did not pick up newly available directories.');
    echo "PASS unknown layout reports setup instructions without failing installation\n";

    $custom = $workspace . '/custom';
    fixture($custom, $package, ['source & code', 'spec/php'], 'tools/vendor', true);
    run([$composer, 'update', '--no-interaction', '--no-progress'], $custom);
    check(!file_exists($custom . '/.gitignore'), 'Installation created an unnecessary .gitignore.');
    run([PHP_BINARY, 'tools/vendor/bin/phpcs'], $custom);
    run([PHP_BINARY, 'tools/vendor/bin/phpstan', 'analyse', '--no-progress'], $custom);
    echo "PASS custom vendor-dir, source/test paths and XML escaping\n";

    $existing = configurations($custom);
    $metadata = json_decode(file_get_contents($custom . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $metadata['extra']['php-quality-config']['paths'] = ['old-directory-that-no-longer-exists'];
    writeJson($custom . '/composer.json', (object) $metadata);
    run([$composer, 'install', '--no-interaction', '--no-progress', '--no-scripts'], $custom);
    check(configurations($custom) === $existing, 'Existing configurations must not depend on old generation settings.');
    echo "PASS existing configurations ignore outdated generation settings\n";

    $legacy = $workspace . '/legacy-package';
    mkdir($legacy);

    foreach (['src', 'phpcs', 'phpstan', 'twigcs'] as $folder) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($package . '/' . $folder, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            $target = $legacy . substr($file->getPathname(), strlen($package));

            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }

            copy($file->getPathname(), $target);
        }
    }

    $metadata = json_decode(file_get_contents($package . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $metadata['type'] = 'library';
    $metadata['version'] = '1.99.0';
    unset($metadata['extra']);
    writeJson($legacy . '/composer.json', (object) $metadata);
    $upgrade = $workspace . '/upgrade';
    fixture($upgrade, $legacy);
    run([$composer, 'update', '--no-interaction', '--no-progress', '--no-scripts'], $upgrade);
    check(!file_exists($upgrade . '/phpcs.xml'), 'Legacy library unexpectedly configured consumer.');
    $metadata = json_decode(file_get_contents($package . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $metadata['version'] = '2.0.0';
    writeJson($legacy . '/composer.json', (object) $metadata);
    run([$composer, 'update', 'besmartand-pro/php-quality-config', '--no-interaction', '--no-progress', '--no-scripts'], $upgrade);
    check(configurations($upgrade) === $original, 'Library-to-plugin upgrade did not configure consumer.');
    run([PHP_BINARY, 'vendor/bin/phpcs'], $upgrade);
    run([PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress'], $upgrade);
    echo "PASS migration from library to composer-plugin\n";

    run([$composer, 'remove', '--dev', 'besmartand-pro/php-quality-config', '--no-interaction', '--no-progress', '--no-scripts'], $default);
    check(configurations($default) === $original, 'Uninstall changed project-owned configurations.');
    echo "PASS uninstall retains project configurations\n";
} finally {
    // Only the uniquely created test workspace is removed.
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($workspace, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($iterator as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }

    rmdir($workspace);
}
