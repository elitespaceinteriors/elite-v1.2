<?php

namespace App\Livewire;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class UserProfile extends Component
{
    use WithFileUploads;

    public string $phoneNumber = '';

    public $profilePhoto;

    public function mount(): void
    {
        $this->phoneNumber = (string) (auth()->user()->phone_number ?? '');
    }

    public function save(): void
    {
        $this->validate([
            'phoneNumber' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\-\s]*$/'],
            'profilePhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=3000,max_height=3000'],
        ]);

        $user = auth()->user();
        $before = ['phone_set' => filled($user->phone_number), 'photo_set' => filled($user->profile_photo_path)];
        $attributes = ['phone_number' => trim($this->phoneNumber) ?: null];
        if ($this->profilePhoto) {
            $attributes['profile_photo_path'] = $this->profilePhoto->store('profile-photos/'.$user->id, 'local');
        }
        $user->forceFill($attributes)->save();
        $this->profilePhoto = null;

        app(AuditLogger::class)->record('user.profile_updated', $user, $before, [
            'phone_set' => filled($user->phone_number),
            'photo_set' => filled($user->profile_photo_path),
        ]);
        $this->dispatch('toast', message: 'Profile saved.', type: 'success');
    }

    public function render(): mixed
    {
        return view('livewire.user-profile')->layout('components.layouts.app', ['title' => 'My profile']);
    }
}
