<?php
namespace Tests\Feature\Mirror;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
class BusinessBrandingTest extends MirrorTestCase
{
    private User $owner;
    private Business $shop;
    protected function setUp(): void
    {
        parent::setUp(); Storage::fake('local');
        $this->owner = User::factory()->create();
        $this->shop = Business::create(['name' => 'DarlzzMart']);
        $this->shop->members()->attach($this->owner->id, ['role' => 'owner', 'status' => 'active']);
    }
    private function path(string $suffix = ''): string { return '/api/v1/businesses/'.$this->shop->id.'/branding'.$suffix; }
    private function details(array $changes = []): array
    {
        return array_merge(['version' => 1, 'name' => 'DarlzzMart', 'timezone' => 'Asia/Colombo', 'currency' => 'LKR', 'country_code' => 'LK', 'contact_email' => 'shop@example.com', 'contact_phone' => '+94 77 123 4567', 'address' => 'Colombo', 'website_url' => 'https://example.com', 'brand_primary' => '#123abc', 'brand_accent' => '#ffeedd', 'preferred_language' => 'ta'], $changes);
    }
    private function logo(string $base64 = 'iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAIAAAAlC+aJAAAAZUlEQVR4nO3PQQ3AIADAQEAJGhCBf0kTweOypKegnfue8WdLB7xqQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQGtAa0BrQPsA51YBGLO6S/sAAAAASUVORK5CYII='): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.png', base64_decode($base64));
    }
    private function member(string $role = 'sales_staff'): User
    {
        $user = User::factory()->create(); $this->shop->members()->attach($user->id, ['role' => $role, 'status' => 'active']); return $user;
    }
    public function test_existing_workspace_starts_with_pending_setup_without_changing_owner(): void
    {
        $this->actingAs($this->owner)->getJson($this->path())->assertOk()->assertJsonPath('business.brand_primary', '#214B3A')->assertJsonPath('business.version', 1)->assertJsonPath('progress.percent', 0)->assertJsonPath('can_edit', true)->assertJsonMissingPath('business.logo_path');
        $this->assertDatabaseHas('business_memberships', ['user_id' => $this->owner->id, 'role' => 'owner']);
    }
    public function test_guest_unverified_and_foreign_accounts_cannot_access_branding(): void
    {
        $this->getJson($this->path())->assertUnauthorized();
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->getJson($this->path())->assertForbidden();
        $foreign = User::factory()->create();
        $this->actingAs($foreign)->getJson($this->path())->assertNotFound();
        $this->patchJson($this->path(), $this->details())->assertNotFound();
        $this->postJson($this->path('/complete'), ['version' => 1])->assertNotFound();
        $this->getJson($this->path('/logo'))->assertNotFound();
    }
    public function test_owner_saves_valid_details_and_branding_and_server_computes_progress(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details(['setup_confirmed_at' => now(), 'logo_path' => '/foreign/logo.png', 'role' => 'admin']))->assertOk()->assertJsonPath('business.brand_primary', '#123ABC')->assertJsonPath('business.preferred_language', 'ta')->assertJsonPath('business.version', 2)->assertJsonPath('progress.percent', 67)->assertJsonPath('progress.ready_to_confirm', true)->assertJsonPath('progress.confirmed_at', null)->assertJsonPath('business.logo_url', null);
        $this->assertDatabaseHas('businesses', ['id' => $this->shop->id, 'contact_email' => 'shop@example.com']);
    }
    public function test_admin_can_manage_branding_but_staff_and_branch_manager_cannot(): void
    {
        $admin = $this->member('admin');
        $this->actingAs($admin)->patchJson($this->path(), $this->details())->assertOk();
        foreach (['sales_staff', 'branch_manager'] as $role) {
            $user = $this->member($role);
            $this->actingAs($user)->getJson($this->path())->assertOk()->assertJsonPath('can_edit', false);
            $this->patchJson($this->path(), $this->details(['version' => 2]))->assertForbidden();
            $this->postJson($this->path('/complete'), ['version' => 2])->assertForbidden();
            $this->post($this->path('/logo'), ['version' => 2, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertForbidden();
            $this->deleteJson($this->path('/logo'), ['version' => 2])->assertForbidden();
        }
    }
    public function test_invalid_colours_urls_country_and_language_are_rejected(): void
    {
        foreach ([['brand_primary' => 'red'], ['brand_accent' => '#fff'], ['website_url' => 'javascript:alert(1)'], ['country_code' => 'XX'], ['preferred_language' => 'de'], ['timezone' => 'Mars/Orbit'], ['contact_email' => 'invalid'], ['contact_phone' => 'abc']] as $invalid) {
            $this->actingAs($this->owner)->patchJson($this->path(), $this->details($invalid))->assertUnprocessable();
        }
        $this->assertSame(1, $this->shop->fresh()->branding_version);
    }
    public function test_setup_cannot_be_confirmed_until_contact_and_brand_preferences_are_saved(): void
    {
        $this->actingAs($this->owner)->postJson($this->path('/complete'), ['version' => 1])->assertUnprocessable();
        $this->assertNull($this->shop->fresh()->setup_confirmed_at);
    }
    public function test_confirming_business_setup_does_not_require_a_logo_or_activate_other_modules(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details())->assertOk();
        $this->postJson($this->path('/complete'), ['version' => 2])->assertOk()->assertJsonPath('progress.percent', 100)->assertJsonPath('business.setup_confirmed', true)->assertJsonPath('business.version', 3);
        $this->postJson($this->path('/complete'), ['version' => 3])->assertOk()->assertJsonPath('business.version', 3);
    }
    public function test_detail_changes_invalidate_confirmation_and_increment_version(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details())->assertOk();
        $this->postJson($this->path('/complete'), ['version' => 2])->assertOk();
        $this->patchJson($this->path(), $this->details(['version' => 3, 'name' => 'New name']))->assertOk()->assertJsonPath('business.setup_confirmed', false)->assertJsonPath('business.version', 4);
    }
    public function test_legacy_business_settings_update_also_invalidates_stale_onboarding_form(): void
    {
        $this->actingAs($this->owner)->patchJson('/api/v1/businesses/'.$this->shop->id, ['name' => 'Updated', 'timezone' => 'UTC', 'currency' => 'USD'])->assertOk();
        $this->patchJson($this->path(), $this->details())->assertConflict();
        $this->assertSame('Updated', $this->shop->fresh()->name);
    }
    public function test_stale_version_cannot_overwrite_details_upload_or_delete_logo(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details())->assertOk();
        $this->patchJson($this->path(), $this->details(['name' => 'Stale']))->assertConflict();
        $this->post($this->path('/logo'), ['version' => 1, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertConflict();
        $this->deleteJson($this->path('/logo'), ['version' => 1])->assertConflict();
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
    public function test_valid_logo_is_private_and_can_only_be_loaded_by_active_workspace_members(): void
    {
        $this->actingAs($this->owner)->post($this->path('/logo'), ['version' => 1, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('business.version', 2)->assertJsonMissingPath('business.logo_path');
        $path = $this->shop->fresh()->logo_path;
        $this->assertStringStartsWith('branding/'.$this->shop->id.'/', $path);
        Storage::disk('local')->assertExists($path);
        $this->get($this->path('/logo'))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $staff = $this->member();
        $this->actingAs($staff)->get($this->path('/logo'))->assertOk();
        $this->shop->members()->updateExistingPivot($staff->id, ['status' => 'inactive']);
        $this->getJson($this->path('/logo'))->assertNotFound();
    }
    public function test_replacement_and_removal_delete_superseded_logo_files(): void
    {
        $this->actingAs($this->owner)->post($this->path('/logo'), ['version' => 1, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertOk();
        $old = $this->shop->fresh()->logo_path;
        $this->post($this->path('/logo'), ['version' => 2, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertOk();
        $new = $this->shop->fresh()->logo_path;
        $this->assertNotSame($old, $new); Storage::disk('local')->assertMissing($old); Storage::disk('local')->assertExists($new);
        $this->deleteJson($this->path('/logo'), ['version' => 3])->assertOk()->assertJsonPath('business.logo_url', null);
        Storage::disk('local')->assertMissing($new);
        $this->getJson($this->path('/logo'))->assertNotFound();
    }
    public function test_svg_non_images_oversize_and_invalid_dimensions_are_rejected(): void
    {
        $this->actingAs($this->owner);
        foreach ([UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;'), UploadedFile::fake()->create('logo.png', 2049, 'image/png'), $this->logo('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAGUlEQVR4nGNUcDNiIAUwkaR6VMOohiGlAQAEbAC4/dntDAAAAABJRU5ErkJggg=='), $this->logo('iVBORw0KGgoAAAANSUhEUgAAEAEAAAAgCAIAAADycUGGAAAB70lEQVR4nO3bQRHAIADAsDElaEAE/iVhYb/Ru0RBDXTMvR4AAAAAAAAAAAAAAOB6798BAAAAAAAAAAAAAADAJx4AAAAAAAAAAAAAAABo8AAAAAAAAAAAAAAAAECDBwAAAAAAAAAAAAAAABo8AAAAAAAAAAAAAAAA0OABAAAAAAAAAAAAAACABg8AAAAAAAAAAAAAAAA0eAAAAAAAAAAAAAAAAKDBAwAAAAAAAAAAAAAAAA0eAAAAAAAAAAAAAAAAaPAAAAAAAAAAAAAAAABAgwcAAAAAAAAAAAAAAAAaPAAAAAAAAAAAAAAAANDgAQAAAAAAAAAAAAAAgAYPAAAAAAAAAAAAAAAANHgAAAAAAAAAAAAAAACgwQMAAAAAAAAAAAAAAAANHgAAAAAAAAAAAAAAAGjwAAAAAAAAAAAAAAAAQIMHAAAAAAAAAAAAAAAAGjwAAAAAAAAAAAAAAADQ4AEAAAAAAAAAAAAAAIAGDwAAAAAAAAAAAAAAADR4AAAAAAAAAAAAAAAAoMEDAAAAAAAAAAAAAAAADR4AAAAAAAAAAAAAAABo8AAAAAAAAAAAAAAAAECDBwAAAAAAAAAAAAAAABo8AAAAAAAAAAAAAAAA0OABAAAAAAAAAAAAAACABg8AAAAAAAAAAAAAAAA0HJxIANjR/859AAAAAElFTkSuQmCC')] as $file) {
            $this->post($this->path('/logo'), ['version' => 1, 'logo' => $file], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
    public function test_logo_change_clears_previous_setup_confirmation(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details())->assertOk();
        $this->postJson($this->path('/complete'), ['version' => 2])->assertOk();
        $this->post($this->path('/logo'), ['version' => 3, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('business.setup_confirmed', false);
    }
    public function test_foreign_business_cannot_retrieve_another_business_logo(): void
    {
        $this->actingAs($this->owner)->post($this->path('/logo'), ['version' => 1, 'logo' => $this->logo()], ['Accept' => 'application/json'])->assertOk();
        $foreign = User::factory()->create();
        $this->actingAs($foreign)->getJson($this->path('/logo'))->assertNotFound();
    }
    public function test_business_list_contains_brand_card_data_without_private_storage_paths(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details())->assertOk();
        $this->getJson('/api/v1/businesses')->assertOk()->assertJsonPath('businesses.0.brand_primary', '#123ABC')->assertJsonPath('businesses.0.preferred_language', 'ta')->assertJsonMissingPath('businesses.0.logo_path');
    }
    public function test_saving_unchanged_details_preserves_confirmation_and_version(): void
    {
        $this->actingAs($this->owner)->patchJson($this->path(), $this->details())->assertOk();
        $this->postJson($this->path('/complete'), ['version' => 2])->assertOk();
        $this->patchJson($this->path(), $this->details(['version' => 3]))->assertOk()->assertJsonPath('business.version', 3)->assertJsonPath('business.setup_confirmed', true);
    }
}
