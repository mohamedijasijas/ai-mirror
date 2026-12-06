<?php
namespace Tests\Feature\Mirror;
use App\Models\Business;
use App\Models\User;
class TenantIsolationTest extends MirrorTestCase
{
    private function business(User $user, string $name, string $role = 'owner'): Business
    {
        $business = Business::create(['name' => $name]);
        $user->businesses()->attach($business->id, ['role' => $role, 'status' => 'active']);
        return $business;
    }
    public function test_list_returns_only_active_memberships_for_the_signed_in_user(): void
    {
        $owner = User::factory()->create(); $other = User::factory()->create();
        $a = $this->business($owner, 'Shop A'); $b = $this->business($other, 'Shop B');
        $this->actingAs($owner)->getJson('/api/v1/businesses')->assertOk()->assertJsonCount(1, 'businesses')->assertJsonPath('businesses.0.id', $a->id)->assertJsonMissing(['id' => $b->id]);
    }
    public function test_foreign_business_cannot_be_read_updated_or_selected(): void
    {
        $owner = User::factory()->create(); $other = User::factory()->create();
        $this->business($owner, 'Shop A'); $b = $this->business($other, 'Shop B');
        $this->actingAs($owner)->getJson('/api/v1/businesses/'.$b->id)->assertNotFound();
        $this->patchJson('/api/v1/businesses/'.$b->id, ['name' => 'Stolen', 'timezone' => 'UTC', 'currency' => 'USD'])->assertNotFound();
        $this->postJson('/api/v1/businesses/'.$b->id.'/select')->assertNotFound();
        $this->assertSame('Shop B', $b->fresh()->name);
    }
    public function test_switching_resolves_only_the_selected_owned_workspace(): void
    {
        $user = User::factory()->create(); $a = $this->business($user, 'A'); $b = $this->business($user, 'B');
        $this->actingAs($user)->postJson('/api/v1/businesses/'.$a->id.'/select')->assertOk();
        $this->getJson('/api/v1/workspace')->assertJsonPath('business.id', $a->id);
        $this->postJson('/api/v1/businesses/'.$b->id.'/select')->assertOk();
        $this->getJson('/api/v1/workspace')->assertJsonPath('business.id', $b->id);
    }
    public function test_revocation_blocks_an_already_selected_workspace(): void
    {
        $user = User::factory()->create(); $a = $this->business($user, 'A');
        $this->actingAs($user)->postJson('/api/v1/businesses/'.$a->id.'/select')->assertOk();
        $user->businesses()->updateExistingPivot($a->id, ['status' => 'inactive']);
        $this->getJson('/api/v1/workspace')->assertNotFound();
        $this->getJson('/api/v1/businesses')->assertJsonCount(0, 'businesses')->assertJsonPath('selected_business_id', null);
    }
    public function test_forged_selected_workspace_id_in_session_is_not_trusted(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create(); $b = $this->business($other, 'B');
        $this->actingAs($user)->withSession(['mirror_business_id' => $b->id])->getJson('/api/v1/workspace')->assertNotFound();
    }
    public function test_sales_staff_cannot_edit_business_settings(): void
    {
        $user = User::factory()->create(); $b = $this->business($user, 'A', 'sales_staff');
        $this->actingAs($user)->patchJson('/api/v1/businesses/'.$b->id, ['name' => 'Changed', 'timezone' => 'UTC', 'currency' => 'USD'])->assertForbidden();
        $this->assertSame('A', $b->fresh()->name);
    }
    public function test_business_creation_does_not_accept_foreign_owner_or_role(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create();
        $this->actingAs($user)->postJson('/api/v1/businesses', ['name' => 'New shop', 'timezone' => 'Asia/Colombo', 'currency' => 'LKR', 'user_id' => $other->id, 'role' => 'platform_owner'])->assertCreated()->assertJsonPath('business.role', 'owner');
        $this->assertDatabaseHas('business_memberships', ['user_id' => $user->id, 'role' => 'owner']);
        $this->assertDatabaseMissing('business_memberships', ['user_id' => $other->id]);
    }
    public function test_owner_can_edit_only_valid_settings_and_cannot_change_business_id(): void
    {
        $user = User::factory()->create(); $b = $this->business($user, 'A');
        $this->actingAs($user)->patchJson('/api/v1/businesses/'.$b->id, ['name' => 'Updated', 'timezone' => 'UTC', 'currency' => 'USD', 'id' => 'forged', 'role' => 'platform_owner'])->assertOk()->assertJsonPath('business.id', $b->id)->assertJsonPath('business.role', 'owner');
        $this->patchJson('/api/v1/businesses/'.$b->id, ['name' => 'Invalid', 'timezone' => 'Mars/Orbit', 'currency' => 'BAD'])->assertUnprocessable();
    }
}
