<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingUnit extends Model
{
    protected $fillable = ['code', 'label', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getNameAttribute(): string
    {
        return $this->label;
    }

    public function getSymbolAttribute(): string
    {
        return $this->code;
    }

    public function items(): HasMany
    {
        return $this->hasMany(MboqItem::class, 'unit_id');
    }
}
