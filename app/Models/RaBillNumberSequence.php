<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaBillNumberSequence extends Model
{
    protected $fillable = ['financial_year', 'next_value'];

    protected function casts(): array
    {
        return ['next_value' => 'integer'];
    }
}
