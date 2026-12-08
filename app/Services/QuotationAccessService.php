<?php

namespace App\Services;

use App\Models\QuotationDraft;
use App\Models\QuotationFamilyMember;
use App\Models\QuotationRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class QuotationAccessService
{
    public function assertMayView(User $user, QuotationRevision $revision): void
    {
        if ($user->hasPermission('quotations.view_all')) return;
        if ($user->hasPermission('quotations.members.manage')) return;
        if ($user->hasPermission('quotations.view_own') && (int) $revision->prepared_by === (int) $user->id) return;
        if ($this->familyAccess($user, $revision->quotation_family_id) !== null) return;
        throw new AuthorizationException('You may not view this quotation.');
    }

    public function mayEditRevision(User $user, QuotationRevision $revision): bool
    {
        $familyAccess = $this->familyAccess($user, $revision->quotation_family_id);
        if ($familyAccess !== null) return $familyAccess === 'edit';
        if ($user->hasPermission('quotations.edit_all')) return true;
        if ($user->hasPermission('quotations.revise') && $user->hasPermission('quotations.view_own')
            && (int) $revision->prepared_by === (int) $user->id) return true;
        return false;
    }

    public function assertMayEditRevision(User $user, QuotationRevision $revision): void
    {
        if (! $this->mayEditRevision($user, $revision)) throw new AuthorizationException('You may not edit this quotation.');
    }

    public function mayManageMembers(User $user, int $familyId): bool
    {
        return $user->hasPermission('quotations.members.manage')
            || (int) \App\Models\QuotationFamily::query()->whereKey($familyId)->value('created_by') === (int) $user->id;
    }

    public function assertMayManageMembers(User $user, int $familyId): void
    {
        if (! $this->mayManageMembers($user, $familyId)) throw new AuthorizationException('Only the quotation creator or an authorized administrator may manage members.');
    }

    public function assertMayEditDraft(User $user, QuotationDraft $draft): void
    {
        $familyAccess = $draft->quotation_family_id ? $this->familyAccess($user, $draft->quotation_family_id) : null;
        if ($familyAccess !== null) {
            if ($familyAccess === 'edit') return;
            throw new AuthorizationException('You have view-only access to this quotation.');
        }
        if ((int) $draft->created_by === (int) $user->id && $user->hasPermission('quotations.edit_own')) return;
        if ($user->hasPermission('quotations.edit_all')) return;
        throw new AuthorizationException('You may not edit this draft.');
    }

    public function assertMayModifyRevision(User $user, QuotationRevision $revision): void
    {
        if ($this->familyAccess($user, $revision->quotation_family_id) === 'view') {
            throw new AuthorizationException('You have view-only access to this quotation.');
        }
    }

    public function assertMayCreate(User $user): void
    {
        if (! $user->hasPermission('quotations.create')) throw new AuthorizationException('You may not create quotations.');
    }

    private function familyAccess(User $user, ?int $familyId): ?string
    {
        if (! $familyId) return null;
        return QuotationFamilyMember::query()->where('quotation_family_id', $familyId)
            ->where('user_id', $user->id)->value('access_level');
    }
}
