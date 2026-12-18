<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(RoleCode $roleCode): User
    {
        $role = Role::query()->create([
            'name' => str_replace('_', ' ', $roleCode->value),
            'code' => $roleCode->value,
        ]);

        $user = User::query()->create([
            'name' => 'Test ' . $roleCode->value,
            'email' => strtolower($roleCode->value) . '@example.test',
            'password' => 'test-password',
            'is_active' => true,
        ]);
        $user->roles()->attach($role);

        return $user;
    }

    public function test_only_administrators_can_read_audit_logs(): void
    {
        AuditLog::query()->create([
            'event_type' => 'ADMIN_ACTION',
            'summary' => 'Sensitive administrator activity',
        ]);

        foreach ([RoleCode::SUPER_ADMIN, RoleCode::SUB_ADMIN] as $roleCode) {
            $this->actingAs($this->userWithRole($roleCode))
                ->getJson('/api/v1/audit-logs')
                ->assertOk()
                ->assertJsonFragment(['summary' => 'Sensitive administrator activity']);
        }

        foreach ([RoleCode::FINANCE_OFFICER, RoleCode::AUDITOR] as $roleCode) {
            $this->actingAs($this->userWithRole($roleCode))
                ->getJson('/api/v1/audit-logs')
                ->assertForbidden();
        }
    }
}