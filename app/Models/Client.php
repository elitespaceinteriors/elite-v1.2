<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;

    protected $fillable = ['company_name', 'legacy_identifier', 'billing_address', 'site_address', 'gstin', 'internal_remarks', 'custom_fields', 'is_active', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'custom_fields' => 'array'];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }
}
