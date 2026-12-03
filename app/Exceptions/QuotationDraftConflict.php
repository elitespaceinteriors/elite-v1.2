<?php

namespace App\Exceptions;

use RuntimeException;

class QuotationDraftConflict extends RuntimeException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('This quotation draft changed in another session. Reload the latest version before saving.');
    }
}
