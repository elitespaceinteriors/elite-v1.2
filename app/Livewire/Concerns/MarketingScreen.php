<?php

namespace App\Livewire\Concerns;

use App\Services\ModuleConfigurationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Every request is checked, because actions from an open page do not pass the module's route check. */
trait MarketingScreen
{
    #[Locked]
    public string $notice = '';
    #[Locked]
    public string $noticeTone = 'success';

    public function bootMarketingScreen(ModuleConfigurationService $modules): void
    {
        abort_unless($modules->isEnabled('marketing'), 404);
        Gate::authorize(self::PERMISSION);
    }

    private function tell(string $message, string $tone = 'success'): void
    {
        $this->notice = $message;
        $this->noticeTone = $tone;
    }

    /** Shows why an action was not possible instead of failing. */
    private function attempt(\Closure $action, string $success): bool
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            $this->tell(implode(' ', $exception->validator->errors()->all()), 'warning');

            return false;
        }
        $this->tell($success);

        return true;
    }
}
