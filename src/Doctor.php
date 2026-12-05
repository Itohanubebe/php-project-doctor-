<?php

declare(strict_types=1);

namespace PhpProjectDoctor;

final class Doctor
{
    /** @return list<array{status:string, check:string, detail:string}> */
    public function inspect(string $root): array
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
        $checks = [];
        $add = static function (string $status, string $check, string $detail) use (&$checks): void {
            $checks[] = compact('status', 'check', 'detail');
        };

        $versionOk = PHP_VERSION_ID >= 80100;
        $add($versionOk ? 'PASS' : 'WARN', 'PHP version', 'Running PHP ' . PHP_VERSION . ($versionOk ? '' : '; PHP 8.1 or newer is recommended.'));

        $configFile = $root . '/phpdoctor.json';
        $config = [];
        if (is_file($configFile)) {
            $decoded = json_decode((string) file_get_contents($configFile), true);
            if (is_array($decoded)) {
                $config = $decoded;
            } else {
                $add('WARN', 'Configuration', 'phpdoctor.json is not valid JSON; defaults are being used.');
            }
        }

        $extensions = $config['required_extensions'] ?? ['json', 'mbstring', 'openssl'];
        if (!is_array($extensions)) $extensions = [];
        foreach ($extensions as $extension) {
            if (!is_string($extension) || $extension === '') continue;
            $loaded = extension_loaded($extension);
            $add($loaded ? 'PASS' : 'WARN', 'Extension: ' . $extension, $loaded ? 'Extension is loaded.' : 'Extension is not loaded.');
        }

        $composer = is_file($root . '/composer.json');
        $autoload = is_file($root . '/vendor/autoload.php');
        $add($composer ? 'PASS' : 'WARN', 'Composer manifest', $composer ? 'composer.json exists.' : 'composer.json was not found.');
        if ($composer) $add($autoload ? 'PASS' : 'WARN', 'Composer dependencies', $autoload ? 'vendor/autoload.php exists.' : 'Dependencies may not be installed; run composer install.');

        $envPath = $root . '/.env';
        if (is_file($envPath)) {
            $tracked = false;
            if (is_dir($root . '/.git')) {
                $command = 'git -C ' . escapeshellarg($root) . ' ls-files --error-unmatch .env 2>NUL';
                if (DIRECTORY_SEPARATOR !== '\\') $command = str_replace('2>NUL', '2>/dev/null', $command);
                exec($command, $output, $exitCode);
                $tracked = $exitCode === 0;
            }
            $add($tracked ? 'WARN' : 'PASS', '.env Git tracking', $tracked ? '.env appears to be tracked by Git; remove it from version control and rotate exposed secrets.' : '.env is not reported as tracked (or Git metadata is unavailable).');
            $contents = (string) file_get_contents($envPath);
            if (preg_match('/^\s*APP_DEBUG\s*=\s*(true|1|"true"|\'true\')\s*$/mi', $contents)) {
                $add('WARN', 'Debug mode', 'APP_DEBUG appears enabled in .env; disable it in production.');
            } else {
                $add('PASS', 'Debug mode', 'APP_DEBUG was not detected as enabled in .env.');
            }
        } else {
            $add('INFO', '.env file', 'No .env file found; this may be expected for your project.');
        }

        $directories = $config['writable_directories'] ?? ['storage', 'bootstrap/cache'];
        if (is_array($directories)) {
            foreach ($directories as $directory) {
                if (!is_string($directory) || $directory === '') continue;
                $path = $root . '/' . trim($directory, '/\\');
                if (!file_exists($path)) {
                    $add('INFO', 'Writable directory: ' . $directory, 'Directory does not exist; skip if your project does not need it.');
                } else {
                    $writable = is_dir($path) && is_writable($path);
                    $add($writable ? 'PASS' : 'WARN', 'Writable directory: ' . $directory, $writable ? 'Directory exists and is writable by this process.' : 'Directory is not writable by this process.');
                }
            }
        }
        return $checks;
    }
}
