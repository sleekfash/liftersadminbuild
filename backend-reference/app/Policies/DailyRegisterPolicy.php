<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\DailyRegister;
use App\Models\User;

class DailyRegisterPolicy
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

    public function view(User $user, DailyRegister $register): bool
    {
        if ($user->hasRole(RoleCode::AUDITOR->value)) return true;
        return (int) $user->branch_id === (int) $register->branch_id && $user->hasAnyRole([RoleCode::CREDIT_OFFICER->value, RoleCode::BRANCH_MANAGER->value, RoleCode::FINANCE_OFFICER->value]);
    }

    public function count(User $user, DailyRegister $register): bool
    {
        return $this->sameBranch($user, $register) && $user->hasAnyRole([RoleCode::BRANCH_MANAGER->value, RoleCode::FINANCE_OFFICER->value]);
    }

    public function resolveVariance(User $user, DailyRegister $register): bool
    {
        return $this->sameBranch($user, $register) && $user->hasRole(RoleCode::BRANCH_MANAGER->value);
    }

    public function lock(User $user, DailyRegister $register): bool
    {
        return $this->sameBranch($user, $register) && $user->hasRole(RoleCode::BRANCH_MANAGER->value);
    }

    private function sameBranch(User $user, DailyRegister $register): bool
    {
        return (int) $user->branch_id === (int) $register->branch_id;
    }
}