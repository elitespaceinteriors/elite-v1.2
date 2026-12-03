<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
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

    public function test_setup_is_closed_until_a_server_generated_token_exists(): void
    {
        $this->get('/install')->assertNotFound();

        $this->artisan('install:prepare')->assertExitCode(0);
        $this->get('/install')->assertOk()->assertSee('Unlock installation')->assertSee('Installation token');
    }

    public function test_wizard_requires_the_temporary_token_before_showing_steps(): void
    {
        $setup = app(\App\Services\InstallationService::class);
        $token = $setup->prepare();

        $this->withSession(['installation.authorization' => 'wrong'])->get('/install')->assertOk()->assertSee('Unlock installation')->assertDontSee('1. Server requirements');
        $this->post('/install/unlock', ['token' => 'wrong'])->assertForbidden();
        $this->post('/install/unlock', ['token' => $token])->assertRedirect(route('installation.show'));
        $this->get('/install')->assertOk()->assertSee('1. Server requirements')->assertSee('PHP extension: pdo_mysql');
    }
}
