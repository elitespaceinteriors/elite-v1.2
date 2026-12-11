<div>
    <div class="page-header"><div><div class="eyebrow">Account</div><h1 class="page-title">My profile</h1><p class="page-description">Update the phone number and profile picture shown in your workspace and quotation documents.</p></div></div>
    <section class="panel" style="max-width:760px;margin-top:16px">
        <div class="panel-heading"><div><h2>Profile details</h2><span class="help-text">Your organization name and email come from your account sign-in.</span></div></div>
        <form wire:submit="save" class="panel-content" style="display:grid;gap:16px">
            <div class="profile-photo-field">
                @if($profilePhoto)<img class="profile-photo-preview" src="{{ $profilePhoto->temporaryUrl() }}" alt="Selected profile picture">
                @elseif(auth()->user()->profile_photo_path)<img class="profile-photo-preview" src="{{ route('profile.photo') }}" alt="Profile picture">
                @else <div class="profile-photo-preview profile-photo-placeholder" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>@endif
                <div><label class="field-label" for="profile-photo">Profile picture</label><input id="profile-photo" type="file" accept="image/jpeg,image/png,image/webp" wire:model="profilePhoto" class="input" style="max-width:420px"><p class="help-text">JPG, PNG or WebP, up to 5 MB.</p>@error('profilePhoto')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
            </div>
            <div class="form-grid" style="padding:0;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px">
                <label><span class="field-label">Name</span><input class="input" value="{{ auth()->user()->name }}" disabled></label>
                <label><span class="field-label">Email</span><input class="input" value="{{ auth()->user()->email }}" disabled></label>
                <label><span class="field-label" for="profile-phone">Phone number</span><input id="profile-phone" class="input" type="tel" autocomplete="tel" wire:model="phoneNumber" maxlength="40" placeholder="Add your phone number">@error('phoneNumber')<span class="field-error">{{ $message }}</span>@enderror</label>
            </div>
            <div style="display:flex;justify-content:flex-end"><x-ui-button type="submit" variant="primary" wire:loading.attr="disabled">Save profile</x-ui-button></div>
        </form>
    </section>
</div>
