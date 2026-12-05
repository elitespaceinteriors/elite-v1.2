<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallationWizardTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/install-'.bin2hex(random_bytes(6)));
        config(['installation.directory' => $this->directory]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_first_browser_visit_claims_setup_without_a_terminal_token(): void
    {
        $this->get('/install')->assertOk()->assertSee('1. Server requirements')->assertSee('PHP extension: pdo_mysql')->assertDontSee('Unlock installation');
        $this->assertArrayHasKey('token_hash', app(\App\Services\InstallationService::class)->state());
    }

    public function test_setup_steps_require_the_claiming_browser_session(): void
    {
        $this->get('/install')->assertOk()->assertSee('1. Server requirements');
        $this->post('/install/unlock', ['token' => 'wrong'])->assertForbidden();
        $this->withSession(['installation.authorization' => 'wrong'])->post('/install', ['step' => 1])->assertForbidden();
    }

    public function test_hostinger_database_step_recommends_the_local_same_account_host(): void
    {
        $this->get('/install')->assertOk();
        $setup = app(\App\Services\InstallationService::class);
        $state = $setup->state();
        $state['step'] = 2;
        $setup->save($state);

        $this->get('/install')->assertOk()
            ->assertSee('127.0.0.1')
            ->assertSee('srvNNNN.hstgr.io');
    }
}
