<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The text of a website post as it was last saved from this application. */
class WebsiteBlogText extends Model
{
    protected $fillable = ['post_id', 'content'];
}
