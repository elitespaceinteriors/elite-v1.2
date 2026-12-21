<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;

$applicationRoot = dirname(__DIR__);
$installationDirectory = $applicationRoot.'/storage/app/private/installation';
$installationLockPath = $installationDirectory.'/installed.lock';
$releaseVersionPath = $applicationRoot.'/VERSION.txt';

// Fresh installations run their migrations in the installation wizard.
if (! is_file($installationLockPath)) {
    return true;
}

$releaseVersion = trim((string) @file_get_contents($releaseVersionPath));
if ($releaseVersion === '') {
    error_log('Elite MBOQ release upgrade skipped because VERSION.txt is missing or empty.');

    return false;
}

$completedVersionPath = $installationDirectory.'/release-upgrade-version';
$completedVersion = trim((string) @file_get_contents($completedVersionPath));
if (hash_equals($releaseVersion, $completedVersion)) {
    return true;
}

if (! is_dir($installationDirectory) && ! @mkdir($installationDirectory, 0700, true) && ! is_dir($installationDirectory)) {
    error_log('Elite MBOQ could not create the private release-upgrade directory.');

    return false;
}

$lock = @fopen($installationDirectory.'/release-upgrade.lock', 'c');
if ($lock === false || ! flock($lock, LOCK_EX)) {
    if (is_resource($lock)) {
        fclose($lock);
    }

    error_log('Elite MBOQ could not acquire the release-upgrade lock.');

    return false;
}

try {
    $completedVersion = trim((string) @file_get_contents($completedVersionPath));
    if (hash_equals($releaseVersion, $completedVersion)) {
        return true;
    }

    // Remove a stale config cache before booting Laravel so migrations use the
    // current .env settings. The remaining cache commands run after migration.
    $cachedConfigPath = $applicationRoot.'/bootstrap/cache/config.php';
    if (is_file($cachedConfigPath) && ! @unlink($cachedConfigPath)) {
        throw new RuntimeException('Could not remove the stale configuration cache.');
    }

    $application = require $applicationRoot.'/bootstrap/app.php';
    $console = $application->make(ConsoleKernel::class);
    $console->bootstrap();

    if ($console->call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Pending database migrations did not complete.');
    }

    foreach (['config:clear', 'route:clear', 'cache:clear', 'optimize:clear'] as $command) {
        if ($console->call($command, ['--no-interaction' => true]) !== 0) {
            throw new RuntimeException('A Laravel cache-clear operation did not complete.');
        }
    }

    $temporaryMarkerPath = $completedVersionPath.'.tmp';
    if (@file_put_contents($temporaryMarkerPath, $releaseVersion.PHP_EOL, LOCK_EX) === false
        || ! @rename($temporaryMarkerPath, $completedVersionPath)) {
        @unlink($temporaryMarkerPath);
        throw new RuntimeException('Could not record the completed release upgrade.');
    }

    @chmod($completedVersionPath, 0600);

    return true;
} catch (Throwable $exception) {
    error_log('Elite MBOQ release upgrade failed for '.$releaseVersion.' ('.get_class($exception).').');

    return false;
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
