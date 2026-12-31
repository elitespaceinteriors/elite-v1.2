<?php

namespace App\Services;

use RuntimeException;

/** Carries a message that is safe to show to the user. It never contains the API key or a raw response. */
final class WebsiteBlogException extends RuntimeException
{
}
