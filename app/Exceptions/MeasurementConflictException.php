<?php

namespace App\Exceptions;

use App\Models\RaMeasurement;
use App\Support\MobileBillPresenter;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A phone tried to change a measurement line that someone else changed or deleted in the meantime. */
final class MeasurementConflictException extends RuntimeException
{
    public function __construct(public readonly ?RaMeasurement $current)
    {
        parent::__construct($current ? 'Someone else changed this measurement line.' : 'Someone else deleted this measurement line.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'current' => $this->current ? MobileBillPresenter::line($this->current) : null], 409);
    }

    public function report(): bool
    {
        return true;
    }
}
