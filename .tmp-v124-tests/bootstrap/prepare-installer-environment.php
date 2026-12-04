<?php

declare(strict_types=1);

/*
 * Bootstrap the minimum secure environment for a fresh installation before
 * Laravel loads its configuration. Never recreate a missing environment file
 * after installation has been completed; its APP_KEY protects stored secrets.
 */
$applicationRoot = dirname(__DIR__);
$environmentPath = $applicationRoot.'/.env';
$environmentTemplatePath = $applicationRoot.'/.env.example';
$installationDirectory = $applicationRoot.'/storage/app/private/installation';
$installationLockPath = $installationDirectory.'/installed.lock';
$installationStatePath = $installationDirectory.'/state';

if (is_file($installationLockPath) || is_file($installationStatePath) || is_file($environmentPath)) {
    return;
}

$contents = @file_get_contents($environmentTemplatePath);
if ($contents === false) {
    error_log('Elite MBOQ could not create the initial environment file because .env.example is unavailable.');
    return;
}

$initialValues = [
    'APP_ENV' => 'production',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_DEBUG' => 'false',
    'APP_URL' => 'https://localhost',
    'APP_TIMEZONE' => 'Asia/Kolkata',
    'DB_CONNECTION' => 'sqlite',
    'SESSION_DRIVER' => 'file',
    'CACHE_STORE' => 'file',
    'QUEUE_CONNECTION' => 'sync',
    'LOG_LEVEL' => 'warning',
];

foreach ($initialValues as $key => $value) {
    $line = $key.'='.$value;
    $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
    if (preg_match($pattern, $contents) === 1) {
        $contents = preg_replace_callback($pattern, static fn (array $matches): string => $line, $contents, 1) ?? $contents;
    } else {
        $contents = rtrim($contents).PHP_EOL.$line.PHP_EOL;
    }
}

$previousUmask = umask(0077);
$handle = @fopen($environmentPath, 'x');
umask($previousUmask);

if ($handle === false) {
    if (! is_file($environmentPath)) {
        error_log('Elite MBOQ could not create .env. Ensure the application directory is writable for first-run setup.');
    }
    return;
}

$written = 0;
$length = strlen($contents);
while ($written < $length) {
    $chunkLength = fwrite($handle, substr($contents, $written));
    if ($chunkLength === false || $chunkLength === 0) {
        fclose($handle);
        @unlink($environmentPath);
        error_log('Elite MBOQ could not finish writing the initial environment file.');
        return;
    }
    $written += $chunkLength;
}

fflush($handle);
fclose($handle);
@chmod($environmentPath, 0600);
