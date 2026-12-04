<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\CollectionJournalEntry;
use App\Models\User;

class CollectionJournalPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasAnyRole([RoleCode::SUPER_ADMIN->value, RoleCode::SUB_ADMIN->value])) return true;
        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([RoleCode::CREDIT_OFFICER->value, RoleCode::BRANCH_MANAGER->value, RoleCode::FINANCE_OFFICER->value, RoleCode::AUDITOR->value]);
    }

    public function view(User $user, CollectionJournalEntry $entry): bool
    {
        if ($user->hasRole(RoleCode::AUDITOR->value)) return true;
        return (int) $user->branch_id === (int) $entry->branch_id && $user->hasAnyRole([RoleCode::CREDIT_OFFICER->value, RoleCode::BRANCH_MANAGER->value, RoleCode::FINANCE_OFFICER->value]);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleCode::CREDIT_OFFICER->value) && (int) $user->branch_id > 0;
    }

    public function verify(User $user, CollectionJournalEntry $entry): bool
    {
        return $user->hasRole(RoleCode::BRANCH_MANAGER->value) && (int) $user->branch_id === (int) $entry->branch_id;
    }

    public function reject(User $user, CollectionJournalEntry $entry): bool
    {
        return $this->verify($user, $entry);
    }
}