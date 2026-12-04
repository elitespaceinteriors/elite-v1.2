<?php

namespace App\Services;

use App\Models\QuotationDraft;
use App\Models\QuotationRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class QuotationAccessService
{
    public function assertMayView(User $user, QuotationRevision $revision): void
    {
        if ($user->hasPermission('quotations.view_all')) return;
        if ($user->hasPermission('quotations.view_own') && (int) $revision->prepared_by === (int) $user->id) return;
        throw new AuthorizationException('You may not view this quotation.');
    }

    public function assertMayEditDraft(User $user, QuotationDraft $draft): void
    {
        if ((int) $draft->created_by === (int) $user->id && $user->hasPermission('quotations.edit_own')) return;
        if ($user->hasPermission('quotations.edit_all')) return;
        throw new AuthorizationException('You may not edit this draft.');
    }

    public function assertMayCreate(User $user): void
    {
        if (! $user->hasPermission('quotations.create')) throw new AuthorizationException('You may not create quotations.');
    }
}
