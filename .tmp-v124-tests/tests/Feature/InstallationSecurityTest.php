<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InstallationService;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InstallationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;
    private InstallationService $setup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/install-security-'.bin2hex(random_bytes(6)));
        config(['installation.directory' => $this->directory]);
        $this->setup = app(InstallationService::class);
        $this->setup->prepare();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function atStep(int $step, array $extra = []): array
    {
        $state = array_merge($this->setup->state(), ['step' => $step], $extra);
        $this->setup->save($state);
        $this->withSession(['installation.authorization' => $state['token_hash']]);
        return $state;
    }

    public function test_web_setup_claim_survives_network_changes_and_can_be_reclaimed_before_database_setup(): void
    {
        $firstClaim = $this->setup->claimForWeb('browser-agent-a', '');
        $this->assertSame(2, $firstClaim['web_claim_version']);

        $reclaimed = $this->setup->claimForWeb('browser-agent-b', '');
        $this->assertSame('browser-agent-b', $reclaimed['web_claim_fingerprint']);
        $this->assertSame(1, $reclaimed['step']);
    }

    public function test_legacy_web_claim_is_migrated_to_the_network_independent_fingerprint(): void
    {
        $state = $this->setup->claimForWeb('legacy-network-and-browser-fingerprint', '');
        unset($state['web_claim_version']);
        $this->setup->save($state);

        $migrated = $this->setup->claimForWeb('browser-agent', $state['token_hash']);
        $this->assertSame(2, $migrated['web_claim_version']);
        $this->assertSame('browser-agent', $migrated['web_claim_fingerprint']);
    }

    public function test_web_setup_cannot_be_claimed_by_a_different_browser_after_database_step(): void
    {
        $this->setup->claimForWeb('browser-agent-a', '');
        $state = $this->setup->state();
        $state['step'] = 2;
        $state['database_fingerprint'] = hash('sha256', 'db.example.test|3306|workspace');
        $this->setup->save($state);

        try {
            $this->setup->claimForWeb('browser-agent-b', '');
            $this->fail('A different browser must not take over after database setup begins.');
        } catch (HttpException $exception) {
            $this->assertSame(423, $exception->getStatusCode());
        }
    }

    public function test_expired_or_rotated_token_cannot_advance(): void
    {
        $state = $this->atStep(3);
        $this->setup->prepare();
        $this->post('/install', ['step' => 3, 'skip' => 1])->assertForbidden();
        $state = $this->atStep(3);
        $state['expires_at'] = now()->subMinute()->timestamp;
        $this->setup->save($state);
        $this->post('/install', ['step' => 3, 'skip' => 1])->assertForbidden();
    }

    public function test_optional_services_can_be_skipped_and_steps_cannot_be_replayed(): void
    {
        $this->atStep(3);
        $this->post('/install', ['step' => 3, 'skip' => 1])->assertRedirect();
        $this->assertSame(4, $this->setup->state()['step']);
        $this->post('/install', ['step' => 3, 'skip' => 1])->assertConflict();
        $this->post('/install', ['step' => 4, 'skip' => 1])->assertRedirect();
        $this->assertSame(5, $this->setup->state()['step']);
        $this->assertArrayNotHasKey('settings', $this->setup->state());
    }

    public function test_optional_credentials_are_encrypted_in_setup_storage_and_never_rendered(): void
    {
        $this->atStep(3);
        $secret = 'SyntheticRedisSecret#42';
        $this->post('/install', ['step' => 3, 'host' => 'redis.example.test', 'port' => 6379, 'password' => $secret])->assertRedirect();
        $this->assertSame($secret, $this->setup->state()['settings']['redis.password']);
        $this->assertStringNotContainsString($secret, file_get_contents($this->setup->path('state')));
        $this->get('/install')->assertDontSee($secret);
    }

    public function test_admin_is_not_created_until_microsoft_test_and_finish(): void
    {
        $this->atStep(5);
        $this->post('/install', ['step' => 5, 'name' => 'Synthetic Owner', 'email' => 'owner@example.test', 'password' => 'SyntheticPassword#42', 'password_confirmation' => 'SyntheticPassword#42'])->assertRedirect();
        $this->assertDatabaseCount('users', 0);
        $state = $this->setup->state();
        $this->assertTrue(Hash::check('SyntheticPassword#42', $state['admin']['password']));
        $this->post('/install', ['step' => 6, 'action' => 'finish'])->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_finish_creates_one_super_admin_and_permanently_closes_setup(): void
    {
        $this->seed(PermissionRoleSeeder::class);
        $this->atStep(6, ['entra_tested' => true, 'admin' => ['name' => 'Synthetic Owner', 'email' => 'owner@example.test', 'password' => Hash::make('SyntheticPassword#42')], 'identity' => ['tenant' => '11111111-1111-4111-8111-111111111111', 'object' => '22222222-2222-4222-8222-222222222222']]);
        $this->post('/install', ['step' => 6, 'action' => 'finish'])->assertRedirect(route('installation.local-login'));
        $user = User::query()->sole();
        $this->assertTrue($user->local_admin);
        $this->assertTrue($user->isSuperAdministrator());
        $this->assertTrue($this->setup->installed());
        $this->assertFileDoesNotExist($this->setup->path('state'));
        $this->get('/install')->assertNotFound();
        $this->post('/install', ['step' => 6, 'action' => 'finish'])->assertNotFound();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_install_origin_cannot_redirect_the_connection_test_to_a_different_site(): void
    {
        $this->atStep(6, ['admin' => ['email' => 'owner@example.test']]);
        $this->post('/install', ['step' => 6, 'tenant_id' => '11111111-1111-4111-8111-111111111111', 'client_id' => '22222222-2222-4222-8222-222222222222', 'client_secret' => 'synthetic-secret', 'app_url' => 'https://different.example.test'])->assertRedirect()->assertSessionHas('setup_error');
    }

    public function test_production_recovery_login_requires_https(): void
    {
        file_put_contents($this->setup->path('installed.lock'), 'complete');
        $this->app['env'] = 'production';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $this->get('http://localhost/administrator/login')->assertForbidden();
        $this->post('http://localhost/administrator/login', ['email' => 'owner@example.test', 'password' => 'secret'])->assertForbidden();
    }

    public function test_database_retry_cannot_switch_to_another_target(): void
    {
        $state = $this->atStep(2, ['database_fingerprint' => hash('sha256', 'db.example.test|3306|first_database')]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('same selected database');
        $this->setup->database(['host' => 'db.example.test', 'port' => 3306, 'database' => 'different_database', 'username' => 'synthetic', 'password' => 'synthetic'], $state);
    }
}
