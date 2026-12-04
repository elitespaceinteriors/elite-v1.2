<?php

namespace App\Console\Commands;

use App\Services\InstallationService;
use Illuminate\Console\Command;

final class PrepareInstallation extends Command
{
    protected $signature = 'install:prepare';
    protected $description = 'Create or rotate an expiring installation token (server access required)';

    public function handle(InstallationService $setup): int
    {
        try {
            $token = $setup->exclusively(fn () => $setup->prepare());
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 404) { throw $e; }
            $token = $setup->prepare();
        } catch (\RuntimeException $e) { $this->error($e->getMessage()); return self::FAILURE; }
        $this->info('Open /install over HTTPS. Enter this token (expires in 60 minutes):');
        $this->line($token);
        return self::SUCCESS;
    }
}
