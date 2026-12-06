<?php
namespace Tests\Feature\Mirror;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
class WorkspacePermissionsTest extends MirrorTestCase
{
    private User $owner;
    private Business $shop;
    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = Business::create(['name' => 'Shop A']);
        $this->shop->members()->attach($this->owner->id, ['role' => 'owner', 'status' => 'active']);
    }
    private function member(string $role = 'sales_staff', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $this->shop->members()->attach($user->id, compact('role', 'status'));
        return $user;
    }
    private function path(string $suffix = 'access'): string { return '/api/v1/businesses/'.$this->shop->id.'/'.$suffix; }
    private function change(User $user, array $changes = []): array { return array_merge(['role' => 'admin', 'status' => 'active', 'version' => 1], $changes); }
    public function test_owner_sees_role_matrix_member_versions_and_full_permissions(): void
    {
        $this->actingAs($this->owner)->getJson($this->path())->assertOk()->assertJsonCount(4, 'roles')->assertJsonPath('current_role', 'owner')->assertJsonPath('members.data.0.version', 1)->assertJsonFragment(['members.manage']);
    }
    public function test_admin_can_read_members_and_update_settings_but_not_manage_access(): void
    {
        $admin = $this->member('admin'); $target = $this->member();
        $this->actingAs($admin)->getJson($this->path())->assertOk()->assertJsonCount(3, 'members.data');
        $this->patchJson('/api/v1/businesses/'.$this->shop->id, ['name' => 'Updated', 'timezone' => 'UTC', 'currency' => 'USD'])->assertOk();
        $this->patchJson($this->path('members/'.$target->id), $this->change($target))->assertForbidden();
        $this->postJson($this->path('members'), ['email' => $target->email, 'role' => 'admin'])->assertForbidden();
        $this->getJson($this->path('access-events'))->assertForbidden();
    }
    public function test_branch_manager_and_sales_staff_do_not_receive_other_members_details(): void
    {
        foreach (['branch_manager', 'sales_staff'] as $role) {
            $user = $this->member($role);
            $this->actingAs($user)->getJson($this->path())->assertOk()->assertJsonPath('members', null)->assertJsonPath('permissions', $role === 'branch_manager' ? ['media.capture','inventory.view','inventory.adjust_assigned','catalogue.view','workspace.view','branches.view','branches.update_assigned'] : ['media.capture','inventory.view','catalogue.view','workspace.view','branches.view'])->assertJsonMissing(['email' => $this->owner->email]);
            $this->patchJson('/api/v1/businesses/'.$this->shop->id, ['name' => 'Attack', 'timezone' => 'UTC', 'currency' => 'USD'])->assertForbidden();
            $this->patchJson($this->path('members/'.$user->id), $this->change($user))->assertForbidden();
        }
    }
    public function test_unknown_roles_fail_closed_and_are_excluded_from_workspace_list(): void
    {
        $user = $this->member('platform_owner');
        $this->actingAs($user)->getJson($this->path())->assertForbidden();
        $this->getJson('/api/v1/businesses')->assertJsonCount(0, 'businesses');
    }
    public function test_foreign_business_and_foreign_member_cannot_be_inspected_or_changed(): void
    {
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->getJson($this->path())->assertNotFound();
        $this->postJson($this->path('members'), ['email' => $stranger->email, 'role' => 'admin'])->assertNotFound();
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$stranger->id), $this->change($stranger))->assertNotFound();
        $this->assertDatabaseCount('workspace_access_events', 0);
    }
    public function test_owner_grants_existing_verified_account_access_and_audit_is_recorded(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.com']);
        $this->actingAs($this->owner)->postJson($this->path('members'), ['email' => 'STAFF@example.com', 'role' => 'branch_manager'])->assertCreated();
        $this->assertDatabaseHas('business_memberships', ['business_id' => $this->shop->id, 'user_id' => $user->id, 'role' => 'branch_manager', 'status' => 'active', 'version' => 1]);
        $this->assertDatabaseHas('workspace_access_events', ['business_id' => $this->shop->id, 'actor_user_id' => $this->owner->id, 'target_user_id' => $user->id, 'action' => 'access_granted']);
    }
    public function test_new_owner_and_platform_roles_cannot_be_granted_via_members_endpoint(): void
    {
        $user = User::factory()->create();
        foreach (['owner', 'platform_owner', 'support', 'invented'] as $role) $this->actingAs($this->owner)->postJson($this->path('members'), ['email' => $user->email, 'role' => $role])->assertUnprocessable();
        $this->assertDatabaseCount('business_memberships', 1);
    }
    public function test_unverified_and_unknown_emails_receive_same_grant_validation_error(): void
    {
        $user = User::factory()->unverified()->create();
        foreach ([$user->email, 'unknown@example.com'] as $email) $this->actingAs($this->owner)->postJson($this->path('members'), compact('email') + ['role' => 'admin'])->assertUnprocessable()->assertJsonValidationErrors('email');
    }
    public function test_duplicate_and_inactive_memberships_are_not_duplicated_or_silently_reactivated(): void
    {
        foreach (['active', 'inactive'] as $status) {
            $user = $this->member('sales_staff', $status);
            $this->actingAs($this->owner)->postJson($this->path('members'), ['email' => $user->email, 'role' => 'admin'])->assertConflict();
            $this->assertDatabaseHas('business_memberships', ['user_id' => $user->id, 'status' => $status, 'role' => 'sales_staff']);
        }
        $this->assertDatabaseCount('workspace_access_events', 0);
    }
    public function test_owner_role_and_access_cannot_be_revoked_or_demoted(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$this->owner->id), $this->change($this->owner, ['status' => 'inactive']))->assertForbidden();
        $this->assertDatabaseHas('business_memberships', ['user_id' => $this->owner->id, 'role' => 'owner', 'status' => 'active']);
    }
    public function test_role_change_takes_effect_on_next_request_and_increments_version(): void
    {
        $user = $this->member('admin');
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$user->id), $this->change($user, ['role' => 'sales_staff']))->assertOk();
        $this->assertDatabaseHas('business_memberships', ['user_id' => $user->id, 'version' => 2, 'role' => 'sales_staff']);
        $this->actingAs($user)->patchJson('/api/v1/businesses/'.$this->shop->id, ['name' => 'No', 'timezone' => 'UTC', 'currency' => 'USD'])->assertForbidden();
    }
    public function test_revocation_blocks_selected_workspace_without_removing_other_memberships(): void
    {
        $user = $this->member();
        $other = Business::create(['name' => 'Independent']);
        $other->members()->attach($user->id, ['role' => 'owner', 'status' => 'active']);
        $this->actingAs($user)->postJson($this->path('select'))->assertOk();
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$user->id), $this->change($user, ['role' => 'sales_staff', 'status' => 'inactive']))->assertOk();
        $this->actingAs($user)->getJson('/api/v1/workspace')->assertNotFound();
        $this->getJson('/api/v1/businesses')->assertJsonCount(1, 'businesses')->assertJsonPath('businesses.0.id', $other->id);
    }
    public function test_owner_can_reactivate_revoked_access_with_the_current_version(): void
    {
        $user = $this->member('sales_staff', 'inactive');
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$user->id), $this->change($user, ['role' => 'branch_manager']))->assertOk();
        $this->actingAs($user)->getJson($this->path())->assertOk()->assertJsonPath('current_role', 'branch_manager');
    }
    public function test_stale_update_is_rejected_without_an_additional_audit_or_overwrite(): void
    {
        $user = $this->member();
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$user->id), $this->change($user))->assertOk();
        $this->patchJson($this->path('members/'.$user->id), $this->change($user, ['status' => 'inactive']))->assertConflict();
        $this->assertDatabaseHas('business_memberships', ['user_id' => $user->id, 'role' => 'admin', 'status' => 'active', 'version' => 2]);
        $this->assertDatabaseCount('workspace_access_events', 1);
    }
    public function test_unchanged_form_does_not_create_audit_noise_or_increment_version(): void
    {
        $user = $this->member();
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$user->id), $this->change($user, ['role' => 'sales_staff']))->assertOk();
        $this->assertDatabaseCount('workspace_access_events', 0);
        $this->assertDatabaseHas('business_memberships', ['user_id' => $user->id, 'version' => 1]);
    }
    public function test_invalid_status_and_missing_version_are_rejected(): void
    {
        $user = $this->member();
        $this->actingAs($this->owner)->patchJson($this->path('members/'.$user->id), ['role' => 'admin', 'status' => 'inactive'])->assertUnprocessable();
        $this->patchJson($this->path('members/'.$user->id), $this->change($user, ['status' => 'deleted']))->assertUnprocessable();
    }
    public function test_role_is_specific_to_business_and_does_not_follow_account_globally(): void
    {
        $user = $this->member('sales_staff');
        $other = Business::create(['name' => 'B']);
        $other->members()->attach($user->id, ['role' => 'owner', 'status' => 'active']);
        $this->actingAs($user)->patchJson($this->path('members/'.$this->owner->id), $this->change($this->owner))->assertForbidden();
    }
    public function test_access_audit_is_scoped_and_members_are_paginated(): void
    {
        for ($i = 0; $i < 16; $i++) $this->member();
        $this->actingAs($this->owner)->getJson($this->path())->assertJsonPath('members.total', 17)->assertJsonCount(15, 'members.data')->assertJsonPath('members.last_page', 2);
        $this->getJson($this->path().'?page=2')->assertJsonCount(2, 'members.data');
        $other = Business::create(['name' => 'B']);
        DB::table('workspace_access_events')->insert(['business_id' => $other->id, 'actor_user_id' => $this->owner->id, 'target_user_id' => $this->owner->id, 'action' => 'access_granted', 'before_state' => null, 'after_state' => '{}', 'created_at' => now()]);
        $this->getJson($this->path('access-events'))->assertOk()->assertJsonCount(0, 'events');
    }
}
