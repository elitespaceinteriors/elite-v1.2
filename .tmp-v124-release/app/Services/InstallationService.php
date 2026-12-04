<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Contracts\Encryption\DecryptException;
use RuntimeException;
use Throwable;
use PDO;

final class InstallationService
{
    public function path(string $file): string
    {
        return rtrim((string) config('installation.directory'), '/\\').DIRECTORY_SEPARATOR.$file;
    }

    public function installed(): bool
    {
        if (is_file($this->path('installed.lock'))) {
            return true;
        }

        // Hosting deployments can replace the storage directory while keeping
        // .env and the database. The active Entra super-admin is the durable
        // completion marker in that case; never treat an arbitrary database
        // or a partially migrated install as complete.
        try {
            return DB::table('users')
                ->join('role_user', 'role_user.user_id', '=', 'users.id')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('users.status', 'active')
                ->where('users.local_admin', true)
                ->whereNotNull('users.entra_tenant_id')
                ->whereNotNull('users.entra_object_id')
                ->where('roles.is_super_admin', true)
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    public function prepare(): string
    {
        if ($this->installed()) { throw new RuntimeException('Installation is already complete. Setup cannot be reopened.'); }
        if (! config('app.key')) { throw new RuntimeException('Generate APP_KEY before preparing installation.'); }
        if (! is_dir($this->path(''))) { mkdir($this->path(''), 0700, true); }
        $token = Str::random(64);
        // Rotation retains progress, allowing an operator to resume a failed migration safely.
        $state = is_file($this->path('state')) ? $this->state(false) : ['step' => 1];
        $state['token_hash'] = hash('sha256', $token);
        $state['expires_at'] = now()->addMinutes((int) config('installation.token_lifetime_minutes'))->timestamp;
        $this->save($state);
        return $token;
    }

    /** Claim fresh setup from the first browser that opens the HTTPS installer. */
    public function claimForWeb(string $fingerprint, string $sessionAuthorization): array
    {
        if (! is_dir($this->path('')) && ! @mkdir($this->path(''), 0700, true) && ! is_dir($this->path(''))) {
            throw new RuntimeException('Could not create private installer storage.');
        }

        return $this->exclusively(function () use ($fingerprint, $sessionAuthorization): array {
            if ($this->installed()) { abort(404); }
            if (! is_file($this->path('state'))) { $this->prepare(); }

            $recoveredFromKeyMismatch = false;
            try {
                $state = $this->state(false);
            } catch (DecryptException) {
                $unreadableState = $this->path('state.unreadable-'.Str::random(12));
                if (! @rename($this->path('state'), $unreadableState)) {
                    throw new RuntimeException('Could not safely restart unreadable installer state.');
                }
                $this->prepare();
                $state = $this->state(false);
                $recoveredFromKeyMismatch = true;
            }

            $authorizedSession = $sessionAuthorization !== ''
                && hash_equals((string) $state['token_hash'], $sessionAuthorization);
            $claimedFingerprint = $state['web_claim_fingerprint'] ?? null;
            $changed = false;

            if (! $authorizedSession && is_string($claimedFingerprint) && ! hash_equals($claimedFingerprint, $fingerprint)) {
                $claimVersion = (int) ($state['web_claim_version'] ?? 1);
                $canSafelyReclaim = $claimVersion < 2
                    || ((int) ($state['step'] ?? 1) === 1 && ! isset($state['database_fingerprint']));
                if (! $canSafelyReclaim) {
                    abort(423, 'Setup has progressed in another browser. Continue in the browser that claimed it.');
                }

                $state['web_claim_fingerprint'] = $fingerprint;
                $state['web_claim_version'] = 2;
                $state['token_hash'] = hash('sha256', Str::random(64));
                $state['expires_at'] = now()->addMinutes((int) config('installation.token_lifetime_minutes'))->timestamp;
                $changed = true;
                $claimedFingerprint = $fingerprint;
            }

            if (($state['expires_at'] ?? 0) < now()->timestamp) {
                $state['token_hash'] = hash('sha256', Str::random(64));
                $state['expires_at'] = now()->addMinutes((int) config('installation.token_lifetime_minutes'))->timestamp;
                $changed = true;
            }

            if (! is_string($claimedFingerprint)) {
                $state['web_claim_fingerprint'] = $fingerprint;
                $state['web_claim_version'] = 2;
                if (! $authorizedSession) {
                    $state['token_hash'] = hash('sha256', Str::random(64));
                }
                $changed = true;
            } elseif ((int) ($state['web_claim_version'] ?? 0) !== 2) {
                $state['web_claim_fingerprint'] = $fingerprint;
                $state['web_claim_version'] = 2;
                $changed = true;
            }

            if ($changed) { $this->save($state); }
            if ($recoveredFromKeyMismatch) { $state['_recovered_from_key_mismatch'] = true; }
            return $state;
        });
    }

    public function state(bool $checkExpiry = true): array
    {
        if ($this->installed() || ! is_file($this->path('state'))) { abort(404); }
        $state = json_decode(Crypt::decryptString(file_get_contents($this->path('state'))), true, 512, JSON_THROW_ON_ERROR);
        if ($checkExpiry && ($state['expires_at'] ?? 0) < now()->timestamp) { abort(403, 'Setup expired. Reload the installer from the browser that claimed setup.'); }
        return $state;
    }

    public function save(array $state): void
    {
        $temporary = $this->path('state.'.Str::random(12));
        file_put_contents($temporary, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), LOCK_EX);
        @chmod($temporary, 0600);
        if (! rename($temporary, $this->path('state'))) { throw new RuntimeException('Could not persist setup state.'); }
    }

    public function exclusively(callable $action): mixed
    {
        if (! is_dir($this->path(''))) { abort(404); }
        $handle = fopen($this->path('operation.lock'), 'c');
        if (! $handle || ! flock($handle, LOCK_EX | LOCK_NB)) { abort(409, 'Another installation operation is running.'); }
        try { return $action(); } finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    public function requirements(): array
    {
        $checks = ['PHP 8.3 or newer' => PHP_VERSION_ID >= 80300];
        foreach (['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'xmlwriter', 'zip'] as $extension) {
            $checks['PHP extension: '.$extension] = extension_loaded($extension);
        }
        $checks['Application key generated'] = filled(config('app.key'));
        $checks['Environment file writable'] = is_file(base_path('.env')) && is_writable(base_path('.env'));
        $checks['Storage writable'] = is_writable(storage_path());
        $checks['Bootstrap cache writable'] = is_writable(base_path('bootstrap/cache'));
        $checks['Production assets built'] = is_file(public_path('build/manifest.json'));
        $checks['Configuration cache cleared'] = ! app()->configurationIsCached();
        return $checks;
    }

    public function writeEnvironment(array $values): void
    {
        $path = base_path('.env');
        $content = file_get_contents($path);
        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key) || preg_match('/[\r\n\x00]/', (string) $value)) { throw new RuntimeException('Invalid environment value.'); }
            $quoted = '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], (string) $value).'"';
            $line = $key.'='.$quoted;
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $content = preg_match($pattern, $content) ? preg_replace_callback($pattern, fn () => $line, $content) : rtrim($content).PHP_EOL.$line.PHP_EOL;
        }
        $temporary = $path.'.install-'.Str::random(12);
        file_put_contents($temporary, $content, LOCK_EX);
        @chmod($temporary, 0600);
        if (! rename($temporary, $path)) { @unlink($temporary); throw new RuntimeException('Could not update environment configuration.'); }
    }

    public function database(array $data, array &$state): void
    {
        $fingerprint = hash('sha256', $data['host'].'|'.$data['port'].'|'.$data['database']);
        if (isset($state['database_fingerprint']) && ! hash_equals($state['database_fingerprint'], $fingerprint)) {
            throw new RuntimeException('An interrupted installation must resume on the same selected database.');
        }
        $local = in_array($data['host'], ['localhost', '127.0.0.1', '::1'], true);
        $ca = $data['ca'] ?? '';
        if (! $local && (! $ca || ! is_file($ca) || ! is_readable($ca))) { throw new RuntimeException('Remote databases require a readable server CA bundle.'); }
        $options = [PDO::ATTR_TIMEOUT => 8, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        if ($ca) { $options[PDO::MYSQL_ATTR_SSL_CA] = $ca; $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true; }
        $pdo = new PDO('mysql:host='.$data['host'].';port='.$data['port'].';dbname='.$data['database'].';charset=utf8mb4', $data['username'], $data['password'], $options);
        if (! $local && ! ($pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM)[1] ?? '')) { throw new RuntimeException('Encrypted database transport is required.'); }
        $count = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
        if ($count > 0 && ($state['database_fingerprint'] ?? null) !== $fingerprint) { throw new RuntimeException('Select a new empty database. Existing databases are never overwritten.'); }
        $state['database_fingerprint'] = $fingerprint;
        $this->save($state);
        $this->writeEnvironment(['DB_CONNECTION' => 'mysql', 'DB_HOST' => $data['host'], 'DB_PORT' => $data['port'], 'DB_DATABASE' => $data['database'], 'DB_USERNAME' => $data['username'], 'DB_PASSWORD' => $data['password'], 'DB_URL' => '', 'MYSQL_ATTR_SSL_CA' => $ca, 'MYSQL_ATTR_SSL_VERIFY_SERVER_CERT' => 'true', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'file']);
        config(['database.default' => 'mysql', 'database.connections.mysql.host' => $data['host'], 'database.connections.mysql.port' => $data['port'], 'database.connections.mysql.database' => $data['database'], 'database.connections.mysql.username' => $data['username'], 'database.connections.mysql.password' => $data['password'], 'database.connections.mysql.url' => null, 'database.connections.mysql.options' => $options]);
        DB::purge('mysql');
        if (Artisan::call('migrate', ['--force' => true]) !== 0) { throw new RuntimeException('Migration did not complete. Correct the server issue and retry this step.'); }
        if (Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\DatabaseSeeder', '--force' => true]) !== 0) { throw new RuntimeException('Reference seeding did not complete. Retry this step.'); }
        $state['step'] = 3;
    }
}
