<?php

namespace App\Services;

use App\Models\QuotationRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class QuotationApprovalPolicy
{
    public function assertMayApprove(User $reviewer, QuotationRevision $revision): void
    {
        if (! $reviewer->hasPermission('quotations.approve')) {
            throw new AuthorizationException('You are not allowed to approve quotations.');
        }

        $allowSelfApproval = (bool) app(SettingsService::class)->get('commercial.allow_self_approval')
            || $reviewer->hasPermission('quotations.approve_own');
        if (! $allowSelfApproval && (int) $revision->prepared_by === (int) $reviewer->id) {
            throw new AuthorizationException('A quotation creator cannot approve their own quotation.');
        }
    }
}
