<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'entra_tenant_id', 'entra_object_id', 'status', 'phone_number', 'profile_photo_path'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'local_admin' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_successful_login_at' => 'immutable_datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('assigned_by')->withTimestamps();
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'active'
            && (($this->local_admin === true) || (filled($this->entra_tenant_id)
            && filled($this->entra_object_id)));
    }

    public function isSuperAdministrator(): bool
    {
        return $this->isApproved() && $this->roles()->where('is_super_admin', true)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        return app(\App\Auth\PermissionResolver::class)->allows($this, $permission);
    }
}
