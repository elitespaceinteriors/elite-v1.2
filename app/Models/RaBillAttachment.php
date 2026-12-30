<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaBillAttachment extends Model
{
    protected $fillable = ['ra_bill_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    public function raBill(): BelongsTo
    {
        return $this->belongsTo(RaBill::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
