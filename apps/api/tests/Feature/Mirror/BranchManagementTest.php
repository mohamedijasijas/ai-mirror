<?php
namespace Tests\Feature\Mirror;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
class BranchManagementTest extends MirrorTestCase
{
    private User $owner;
    private Business $shop;
    protected function setUp(): void
    {
        parent::setUp(); $this->owner = User::factory()->create();
        $this->shop = Business::create(['name' => 'DarlzzMart']);
        $this->shop->members()->attach($this->owner->id, ['role'=>'owner','status'=>'active']);
    }
    private function path(string $suffix = ''): string { return '/api/v1/businesses/'.$this->shop->id.'/branches'.$suffix; }
    private function member(string $role): User
    {
        $user=User::factory()->create(); $this->shop->members()->attach($user->id,['role'=>$role,'status'=>'active']); return $user;
    }
    private function hours(): array
    {
        return array_fill_keys(['mon','tue','wed','thu','fri','sat','sun'],['closed'=>false,'opens'=>'09:00','closes'=>'18:00']);
    }
    private function details(array $changes=[]): array
    {
        return array_merge(['name'=>'Colombo Store','code'=>'cmb-01','address'=>'Colombo','phone'=>'+94 77 123 4567','email'=>'shop@example.com','timezone'=>'Asia/Colombo','status'=>'active','opening_hours'=>$this->hours()],$changes);
    }
    private function branch(array $changes=[]): Branch
    {
        $branch = new Branch($this->details(array_merge(['code'=>'CMB-01'],$changes))); $branch->business_id=$this->shop->id; $branch->save(); return $branch->refresh();
    }
    private function assign(Branch $branch, User ...$users): void
    {
        foreach ($users as $user) DB::table('branch_memberships')->insert(['business_id'=>$this->shop->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function test_owner_creates_branch_under_requested_business_and_server_normalizes_code(): void
    {
        $this->actingAs($this->owner)->postJson($this->path(),$this->details(['business_id'=>'forged','version'=>999]))->assertCreated()->assertJsonPath('branch.code','CMB-01')->assertJsonPath('branch.version',1);
        $this->assertDatabaseHas('branches',['business_id'=>$this->shop->id,'code'=>'CMB-01']);
    }
    public function test_guest_unverified_and_foreign_accounts_cannot_access_business_branches(): void
    {
        $branch=$this->branch(); $this->getJson($this->path())->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->getJson($this->path())->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson($this->path())->assertNotFound();
        $this->postJson($this->path(),$this->details())->assertNotFound();
        $this->getJson($this->path('/'.$branch->id))->assertNotFound();
    }
    public function test_admin_can_create_update_and_deactivate_branches(): void
    {
        $admin=$this->member('admin');
        $this->actingAs($admin)->postJson($this->path(),$this->details())->assertCreated();
        $branch=Branch::firstOrFail();
        $this->patchJson($this->path('/'.$branch->id),$this->details(['code'=>'CMB-01','version'=>1,'status'=>'inactive']))->assertOk()->assertJsonPath('branch.status','inactive')->assertJsonPath('branch.version',2);
    }
    public function test_branch_code_is_unique_per_business_and_case_normalized(): void
    {
        $this->branch();
        $this->actingAs($this->owner)->postJson($this->path(),$this->details())->assertUnprocessable();
        $other=Business::create(['name'=>'Other']); $other->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);
        $this->postJson('/api/v1/businesses/'.$other->id.'/branches',$this->details())->assertCreated();
    }
    public function test_foreign_branch_id_cannot_be_used_with_an_owned_business(): void
    {
        $other=Business::create(['name'=>'Other']); $branch=$this->branch(); $branch->business_id=$other->id; $branch->save();
        $this->actingAs($this->owner)->getJson($this->path('/'.$branch->id))->assertNotFound();
        $this->patchJson($this->path('/'.$branch->id),$this->details(['version'=>1]))->assertNotFound();
        $this->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[]])->assertNotFound();
    }
    public function test_manager_and_staff_list_only_assigned_active_branches(): void
    {
        $a=$this->branch();$b=$this->branch(['code'=>'B']);$inactive=$this->branch(['code'=>'C','status'=>'inactive']);
        foreach (['branch_manager','sales_staff'] as $role) {
            $user=$this->member($role);$this->assign($a,$user);$this->assign($inactive,$user);
            $this->actingAs($user)->getJson($this->path())->assertOk()->assertJsonCount(1,'branches')->assertJsonPath('branches.0.id',$a->id)->assertJsonPath('can_manage',false);
            $this->getJson($this->path('/'.$b->id))->assertNotFound();$this->getJson($this->path('/'.$inactive->id))->assertNotFound();
            $this->postJson($this->path(),$this->details(['code'=>'NEW']))->assertForbidden();
        }
    }
    public function test_assigned_manager_can_edit_contact_hours_but_not_name_code_status_or_assignments(): void
    {
        $branch=$this->branch();$manager=$this->member('branch_manager');$this->assign($branch,$manager);
        $body=['version'=>1,'address'=>'New address','phone'=>null,'email'=>null,'timezone'=>'UTC','opening_hours'=>$this->hours()];
        $this->actingAs($manager)->patchJson($this->path('/'.$branch->id),$body)->assertOk()->assertJsonPath('branch.address','New address')->assertJsonPath('branch.version',2);
        foreach (['name'=>'Hijack','code'=>'HIJACK','status'=>'inactive'] as $key=>$value) $this->patchJson($this->path('/'.$branch->id),array_merge($body,['version'=>2,$key=>$value]))->assertUnprocessable();
        $this->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>2,'user_ids'=>[]])->assertForbidden();
    }
    public function test_empty_prohibited_manager_fields_cannot_erase_owner_managed_fields(): void
    {
        $branch=$this->branch();$manager=$this->member('branch_manager');$this->assign($branch,$manager);
        $body=['version'=>1,'address'=>'Colombo','phone'=>null,'email'=>null,'timezone'=>'UTC','opening_hours'=>$this->hours(),'name'=>null,'code'=>'','status'=>null];
        $this->actingAs($manager)->patchJson($this->path('/'.$branch->id),$body)->assertOk()->assertJsonPath('branch.name','Colombo Store')->assertJsonPath('branch.code','CMB-01')->assertJsonPath('branch.status','active');
    }
    public function test_sales_staff_cannot_edit_even_an_assigned_branch(): void
    {
        $branch=$this->branch();$staff=$this->member('sales_staff');$this->assign($branch,$staff);
        $this->actingAs($staff)->getJson($this->path('/'.$branch->id))->assertOk()->assertJsonPath('branch.can_edit',false)->assertJsonPath('branch.assignments',null);
        $this->patchJson($this->path('/'.$branch->id),$this->details(['version'=>1]))->assertForbidden();
    }
    public function test_owner_assigns_managers_and_staff_and_assignment_controls_access(): void
    {
        $branch=$this->branch();$manager=$this->member('branch_manager');$staff=$this->member('sales_staff');
        $this->actingAs($this->owner)->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[$manager->id,$staff->id]])->assertOk()->assertJsonCount(2,'branch.assignments')->assertJsonPath('branch.version',2);
        $this->actingAs($manager)->getJson($this->path('/'.$branch->id))->assertOk()->assertJsonPath('branch.can_edit',true);
    }
    public function test_foreign_inactive_unverified_and_admin_accounts_cannot_be_assigned(): void
    {
        $branch=$this->branch();$foreign=User::factory()->create();$inactive=$this->member('sales_staff');$this->shop->members()->updateExistingPivot($inactive->id,['status'=>'inactive']);
        $unverified=$this->member('sales_staff');$unverified->forceFill(['email_verified_at'=>null])->save();$admin=$this->member('admin');
        foreach ([$foreign,$inactive,$unverified,$admin,$this->owner] as $user) $this->actingAs($this->owner)->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[$user->id]])->assertUnprocessable();
        $this->assertDatabaseCount('branch_memberships',0);
    }
    public function test_duplicate_assignment_ids_are_rejected(): void
    {
        $branch=$this->branch();$staff=$this->member('sales_staff');
        $this->actingAs($this->owner)->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[$staff->id,$staff->id]])->assertUnprocessable();
    }
    public function test_removing_assignment_immediately_denies_previously_allowed_branch(): void
    {
        $branch=$this->branch();$staff=$this->member('sales_staff');$this->assign($branch,$staff);
        $this->actingAs($staff)->getJson($this->path('/'.$branch->id))->assertOk();
        $this->actingAs($this->owner)->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[]])->assertOk();
        $this->actingAs($staff)->getJson($this->path('/'.$branch->id))->assertNotFound();
    }
    public function test_inactive_branch_is_hidden_from_assigned_members_but_visible_to_owner(): void
    {
        $branch=$this->branch();$manager=$this->member('branch_manager');$this->assign($branch,$manager);
        $this->actingAs($this->owner)->patchJson($this->path('/'.$branch->id),$this->details(['version'=>1,'status'=>'inactive']))->assertOk();
        $this->actingAs($manager)->getJson($this->path('/'.$branch->id))->assertNotFound();
        $this->actingAs($this->owner)->getJson($this->path().'?status=inactive')->assertJsonCount(1,'branches');
        $this->patchJson($this->path('/'.$branch->id),$this->details(['version'=>2,'status'=>'active']))->assertOk();
        $this->actingAs($manager)->getJson($this->path('/'.$branch->id))->assertOk();
    }
    public function test_global_role_change_clears_assignments_and_invalidates_open_branch_forms(): void
    {
        $branch=$this->branch();$manager=$this->member('branch_manager');$this->assign($branch,$manager);
        $this->actingAs($this->owner)->patchJson('/api/v1/businesses/'.$this->shop->id.'/members/'.$manager->id,['role'=>'sales_staff','status'=>'active','version'=>1])->assertOk();
        $this->assertDatabaseCount('branch_memberships',0);$this->assertSame(2,$branch->fresh()->version);
        $this->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[$manager->id]])->assertConflict();
        $this->actingAs($manager)->getJson($this->path('/'.$branch->id))->assertNotFound();
    }
    public function test_business_revocation_clears_only_that_business_branch_assignments(): void
    {
        $branch=$this->branch();$staff=$this->member('sales_staff');$this->assign($branch,$staff);
        $this->actingAs($this->owner)->patchJson('/api/v1/businesses/'.$this->shop->id.'/members/'.$staff->id,['role'=>'sales_staff','status'=>'inactive','version'=>1])->assertOk();
        $this->assertDatabaseCount('branch_memberships',0);
        $this->actingAs($staff)->getJson($this->path())->assertNotFound();
    }
    public function test_stale_detail_and_assignment_versions_are_rejected(): void
    {
        $branch=$this->branch();
        $this->actingAs($this->owner)->patchJson($this->path('/'.$branch->id),$this->details(['version'=>1,'name'=>'New']))->assertOk();
        $this->patchJson($this->path('/'.$branch->id),$this->details(['version'=>1,'name'=>'Stale']))->assertConflict();
        $this->putJson($this->path('/'.$branch->id.'/assignments'),['version'=>1,'user_ids'=>[]])->assertConflict();
        $this->assertSame('New',$branch->fresh()->name);
    }
    public function test_all_seven_days_are_required_and_overnight_or_invalid_hours_are_rejected(): void
    {
        $hours=$this->hours();unset($hours['sun']);
        $this->actingAs($this->owner)->postJson($this->path(),$this->details(['opening_hours'=>$hours]))->assertUnprocessable();
        foreach ([['opens'=>'22:00','closes'=>'06:00'],['opens'=>'09:00','closes'=>'09:00'],['opens'=>'25:00','closes'=>'26:00'],['opens'=>null,'closes'=>'18:00']] as $invalid) {
            $hours=$this->hours();$hours['mon']=array_merge(['closed'=>false],$invalid);
            $this->postJson($this->path(),$this->details(['opening_hours'=>$hours]))->assertUnprocessable();
        }
    }
    public function test_closed_days_are_normalized_and_unchanged_updates_do_not_increment_version(): void
    {
        $hours=$this->hours();$hours['sun']=['closed'=>true,'opens'=>'09:00','closes'=>'18:00'];
        $this->actingAs($this->owner)->postJson($this->path(),$this->details(['opening_hours'=>$hours]))->assertCreated()->assertJsonPath('branch.opening_hours.sun.opens',null);
        $branch=Branch::firstOrFail();$hours['sun']=['closed'=>true,'opens'=>null,'closes'=>null];
        $this->patchJson($this->path('/'.$branch->id),$this->details(['version'=>1,'opening_hours'=>$hours]))->assertOk()->assertJsonPath('branch.version',1);
    }
    public function test_candidates_are_business_scoped_and_not_exposed_to_lower_roles(): void
    {
        $manager=$this->member('branch_manager');$staff=$this->member('sales_staff');$this->member('admin');User::factory()->create();
        $url='/api/v1/businesses/'.$this->shop->id.'/branch-candidates';
        $this->actingAs($this->owner)->getJson($url)->assertOk()->assertJsonCount(2,'members');
        $this->actingAs($manager)->getJson($url)->assertForbidden();$this->actingAs($staff)->getJson($url)->assertForbidden();
    }
    public function test_branch_filter_and_pagination_preserve_scope(): void
    {
        for($i=0;$i<13;$i++)$this->branch(['name'=>'Store '.$i,'code'=>'CODE-'.$i]);
        $this->actingAs($this->owner)->getJson($this->path())->assertJsonCount(12,'branches')->assertJsonPath('last_page',2);
        $this->getJson($this->path().'?page=2')->assertJsonCount(1,'branches');
        $this->getJson($this->path().'?q=CODE-12')->assertJsonCount(1,'branches');
    }
    public function test_database_rejects_cross_business_branch_assignment_even_when_bypassing_controller(): void
    {
        $branch=$this->branch();$foreign=User::factory()->create();
        $other=Business::create(['name'=>'Other']);$other->members()->attach($foreign->id,['role'=>'sales_staff','status'=>'active']);
        $this->expectException(QueryException::class);
        DB::table('branch_memberships')->insert(['business_id'=>$this->shop->id,'branch_id'=>$branch->id,'user_id'=>$foreign->id]);
    }
}
