<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommercialTemplate extends Model
{
    protected $fillable = ['name', 'terms', 'inclusions', 'exclusions', 'is_default', 'is_active', 'created_by', 'updated_by'];
    protected function casts(): array { return ['is_default' => 'boolean', 'is_active' => 'boolean']; }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function updater(): BelongsTo { return $this->belongsTo(User::class, 'updated_by'); }
}
