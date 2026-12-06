<?php
namespace Tests\Feature\Mirror;
use App\Models\Branch;
use App\Models\Business;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
class StaffInvitationTest extends MirrorTestCase
{
    private User $owner;
    private Business $shop;
    protected function setUp(): void
    {
        parent::setUp();Notification::fake();$this->owner=User::factory()->create();$this->shop=Business::create(['name'=>'DarlzzMart']);
        $this->shop->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);
    }
    private function path(string $suffix=''): string { return '/api/v1/businesses/'.$this->shop->id.'/staff-invitations'.$suffix; }
    private function token(string $url): string { parse_str(parse_url($url,PHP_URL_FRAGMENT),$parts);return $parts['token']; }
    private function issue(string $email='staff@example.com',string $role='sales_staff',array $branches=[]): array
    {
        $data=$this->actingAs($this->owner)->postJson($this->path(),['email'=>$email,'role'=>$role,'branch_ids'=>$branches])->assertCreated()->json();
        return [$data['invitation'],$this->token($data['invite_url'])];
    }
    private function branch(string $status='active'): Branch
    {
        $b=new Branch(['name'=>'Main','code'=>'BR-'.Branch::count(),'address'=>'Colombo','timezone'=>'Asia/Colombo','opening_hours'=>array_fill_keys(['mon','tue','wed','thu','fri','sat','sun'],['closed'=>false,'opens'=>'09:00','closes'=>'18:00']),'status'=>$status]);$b->business_id=$this->shop->id;$b->save();return $b->refresh();
    }
    private function signup(string $token,array $changes=[]): array { return array_merge(['token'=>$token,'name'=>'New Staff','password'=>'StaffPassword1234','password_confirmation'=>'StaffPassword1234'],$changes); }
    private function guest(): void { Auth::logout();$this->app['session']->flush(); }
    public function test_owner_creates_hashed_invitation_without_granting_membership(): void
    {
        [$invite,$token]=$this->issue('STAFF@example.com');$stored=StaffInvitation::firstOrFail();
        $this->assertSame(hash('sha256',$token),$stored->getRawOriginal('token_hash'));$this->assertNotSame($token,$stored->getRawOriginal('token_hash'));
        $this->assertSame('staff@example.com',$invite['email']);$this->assertArrayNotHasKey('token_hash',$invite);
        $this->assertDatabaseCount('business_memberships',1);$this->assertDatabaseCount('users',1);
        Notification::assertSentOnDemand(StaffInvitationMail::class);
        $this->getJson($this->path())->assertOk()->assertJsonMissingPath('invitations.0.token_hash')->assertJsonMissingPath('invitations.0.invite_url');
    }
    public function test_only_owner_can_create_list_resend_or_revoke_invitations(): void
    {
        [$invite]=$this->issue();
        foreach(['admin','branch_manager','sales_staff'] as $role){$user=User::factory()->create();$this->shop->members()->attach($user->id,['role'=>$role,'status'=>'active']);
            $this->actingAs($user)->getJson($this->path())->assertForbidden();
            $this->postJson($this->path(),['email'=>'another@example.com','role'=>'sales_staff','branch_ids'=>[]])->assertForbidden();
            $this->postJson($this->path('/'.$invite['id'].'/resend'),['version'=>1])->assertForbidden();
            $this->postJson($this->path('/'.$invite['id'].'/revoke'),['version'=>1])->assertForbidden();
        }
    }
    public function test_foreign_workspace_owner_cannot_operate_on_invitation_ids(): void
    {
        [$invite]=$this->issue();$other=User::factory()->create();
        $this->actingAs($other)->getJson($this->path())->assertNotFound();
        $this->postJson($this->path('/'.$invite['id'].'/revoke'),['version'=>1])->assertNotFound();
    }
    public function test_new_staff_registration_creates_no_business_and_uses_invited_role_email_and_branch(): void
    {
        $branch=$this->branch();[$invite,$token]=$this->issue('staff@example.com','branch_manager',[$branch->id]);$this->guest();
        $this->postJson('/api/v1/staff-invitations/register',$this->signup($token,['email'=>'attacker@example.com','role'=>'owner','business_name'=>'Not allowed','business_id'=>'forged','branch_ids'=>[]]))->assertCreated()->assertJsonPath('user.email','staff@example.com');
        $user=User::where('email','staff@example.com')->firstOrFail();$this->assertAuthenticatedAs($user);$this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('StaffPassword1234',$user->password));$this->assertDatabaseCount('businesses',1);
        $this->assertDatabaseHas('business_memberships',['user_id'=>$user->id,'business_id'=>$this->shop->id,'role'=>'branch_manager','status'=>'active']);
        $this->assertDatabaseHas('branch_memberships',['user_id'=>$user->id,'branch_id'=>$branch->id,'business_id'=>$this->shop->id]);
        $this->getJson('/api/v1/businesses')->assertJsonCount(1,'businesses')->assertJsonPath('selected_business_id',$this->shop->id);
        $this->assertSame('accepted',StaffInvitation::findOrFail($invite['id'])->state());
        $this->assertDatabaseHas('workspace_access_events',['action'=>'invitation_accepted','target_user_id'=>$user->id]);
    }
    public function test_existing_account_must_sign_in_instead_of_overwriting_password(): void
    {
        $user=User::factory()->create(['email'=>'staff@example.com','password'=>'OriginalPassword123']);[$invite,$token]=$this->issue();$this->guest();
        $this->postJson('/api/v1/staff-invitations/register',$this->signup($token))->assertConflict();
        $this->assertTrue(Hash::check('OriginalPassword123',$user->fresh()->password));$this->assertDatabaseCount('users',2);$this->assertDatabaseCount('business_memberships',1);
    }
    public function test_existing_account_acceptance_preserves_its_owned_business(): void
    {
        $user=User::factory()->create(['email'=>'staff@example.com']);$other=Business::create(['name'=>'Other business']);$other->members()->attach($user->id,['role'=>'owner','status'=>'active']);
        [$invite,$token]=$this->issue();
        $this->actingAs($user)->postJson('/api/v1/staff-invitations/accept',['token'=>$token,'role'=>'owner'])->assertOk();
        $this->assertDatabaseCount('businesses',2);$this->getJson('/api/v1/businesses')->assertJsonCount(2,'businesses');
        $this->assertDatabaseHas('business_memberships',['business_id'=>$this->shop->id,'user_id'=>$user->id,'role'=>'sales_staff']);
    }
    public function test_wrong_signed_in_email_cannot_accept_invitation(): void
    {
        [$invite,$token]=$this->issue();$wrong=User::factory()->create();
        $this->actingAs($wrong)->postJson('/api/v1/staff-invitations/accept',['token'=>$token])->assertForbidden();
        $this->assertNull(StaffInvitation::findOrFail($invite['id'])->accepted_at);$this->assertDatabaseCount('business_memberships',1);
    }
    public function test_existing_unverified_account_is_verified_by_bound_invitation_on_accept(): void
    {
        $user=User::factory()->unverified()->create(['email'=>'staff@example.com']);[$invite,$token]=$this->issue();
        $this->actingAs($user)->postJson('/api/v1/staff-invitations/accept',['token'=>$token])->assertOk();$this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
    public function test_expired_revoked_and_unknown_tokens_cannot_be_previewed_or_used(): void
    {
        [$invite,$token]=$this->issue();StaffInvitation::whereKey($invite['id'])->update(['expires_at'=>now()->subMinute()]);$this->guest();
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$token])->assertStatus(410);
        $this->postJson('/api/v1/staff-invitations/register',$this->signup($token))->assertStatus(410);
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>str_repeat('a',64)])->assertStatus(410);
        [$other,$new]=$this->issue('second@example.com');$this->postJson($this->path('/'.$other['id'].'/revoke'),['version'=>1])->assertOk();$this->guest();
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$new])->assertStatus(410);$this->assertDatabaseCount('users',1);
    }
    public function test_resend_rotates_token_and_invalidates_old_link(): void
    {
        [$invite,$old]=$this->issue();$data=$this->postJson($this->path('/'.$invite['id'].'/resend'),['version'=>1])->assertOk()->assertJsonPath('invitation.version',2)->json();$new=$this->token($data['invite_url']);
        $this->assertNotSame($old,$new);$this->postJson('/api/v1/staff-invitations/preview',['token'=>$old])->assertStatus(410);
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$new])->assertOk();
    }
    public function test_stale_revoke_and_resend_do_not_overwrite_new_token(): void
    {
        [$invite]=$this->issue();$this->postJson($this->path('/'.$invite['id'].'/resend'),['version'=>1])->assertOk();
        $this->postJson($this->path('/'.$invite['id'].'/revoke'),['version'=>1])->assertConflict();
        $this->postJson($this->path('/'.$invite['id'].'/resend'),['version'=>1])->assertConflict();
        $this->assertNull(StaffInvitation::findOrFail($invite['id'])->revoked_at);
    }
    public function test_accepted_token_cannot_be_reused_or_resent(): void
    {
        [$invite,$token]=$this->issue();$this->guest();$this->postJson('/api/v1/staff-invitations/register',$this->signup($token))->assertCreated();
        $this->postJson('/api/v1/staff-invitations/accept',['token'=>$token])->assertStatus(410);
        $this->guest();$this->actingAs($this->owner)->postJson($this->path('/'.$invite['id'].'/resend'),['version'=>2])->assertConflict();
        $this->postJson($this->path('/'.$invite['id'].'/revoke'),['version'=>2])->assertConflict();$this->assertDatabaseCount('business_memberships',2);
    }
    public function test_duplicate_pending_invitation_and_active_member_invitation_are_rejected(): void
    {
        $this->issue();$this->postJson($this->path(),['email'=>'STAFF@example.com','role'=>'admin','branch_ids'=>[]])->assertConflict();
        $this->postJson($this->path(),['email'=>$this->owner->email,'role'=>'admin','branch_ids'=>[]])->assertConflict();$this->assertDatabaseCount('staff_invitations',1);
    }
    public function test_role_escalation_owner_and_platform_roles_are_not_invitable(): void
    {
        foreach(['owner','platform_owner','support','unknown'] as $role)$this->actingAs($this->owner)->postJson($this->path(),['email'=>'staff@example.com','role'=>$role,'branch_ids'=>[]])->assertUnprocessable();
    }
    public function test_foreign_inactive_and_admin_branch_assignments_are_rejected(): void
    {
        $inactive=$this->branch('inactive');$other=Business::create(['name'=>'Other']);$foreign=$this->branch();$foreign->business_id=$other->id;$foreign->code='FOREIGN';$foreign->save();
        foreach([$inactive->id,$foreign->id] as $id)$this->actingAs($this->owner)->postJson($this->path(),['email'=>'staff@example.com','role'=>'sales_staff','branch_ids'=>[$id]])->assertUnprocessable();
        $active=$this->branch();$this->postJson($this->path(),['email'=>'staff@example.com','role'=>'admin','branch_ids'=>[$active->id]])->assertUnprocessable();
    }
    public function test_branch_becoming_inactive_prevents_acceptance_without_partial_account(): void
    {
        $branch=$this->branch();[$invite,$token]=$this->issue('staff@example.com','sales_staff',[$branch->id]);$branch->update(['status'=>'inactive']);$this->guest();
        $this->postJson('/api/v1/staff-invitations/register',$this->signup($token))->assertUnprocessable();
        $this->assertDatabaseCount('users',1);$this->assertDatabaseCount('business_memberships',1);$this->assertNull(StaffInvitation::findOrFail($invite['id'])->accepted_at);
    }
    public function test_issuer_losing_authority_invalidates_pending_invitation(): void
    {
        [$invite,$token]=$this->issue();$this->shop->members()->updateExistingPivot($this->owner->id,['role'=>'admin']);$this->guest();
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$token])->assertStatus(410);
        $this->postJson('/api/v1/staff-invitations/register',$this->signup($token))->assertStatus(410);$this->assertDatabaseCount('users',1);
    }
    public function test_existing_active_membership_created_after_invite_is_not_overwritten(): void
    {
        $user=User::factory()->create(['email'=>'staff@example.com']);[$invite,$token]=$this->issue();$this->shop->members()->attach($user->id,['role'=>'admin','status'=>'active']);
        $this->actingAs($user)->postJson('/api/v1/staff-invitations/accept',['token'=>$token])->assertConflict();
        $this->assertDatabaseHas('business_memberships',['user_id'=>$user->id,'business_id'=>$this->shop->id,'role'=>'admin']);
    }
    public function test_explicit_invitation_can_reactivate_inactive_staff_with_new_role_and_assignments(): void
    {
        $user=User::factory()->create(['email'=>'staff@example.com']);$this->shop->members()->attach($user->id,['role'=>'sales_staff','status'=>'inactive']);$branch=$this->branch();
        [$invite,$token]=$this->issue('staff@example.com','branch_manager',[$branch->id]);
        $this->actingAs($user)->postJson('/api/v1/staff-invitations/accept',['token'=>$token])->assertOk();
        $this->assertDatabaseHas('business_memberships',['user_id'=>$user->id,'role'=>'branch_manager','status'=>'active','version'=>2]);
        $this->assertDatabaseHas('branch_memberships',['user_id'=>$user->id,'branch_id'=>$branch->id]);
    }
    public function test_preview_does_not_accept_or_create_an_account_and_bad_password_rolls_back(): void
    {
        [$invite,$token]=$this->issue();$this->guest();
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$token])->assertOk()->assertJsonPath('business_name','DarlzzMart')->assertJsonPath('email','staff@example.com');
        $this->postJson('/api/v1/staff-invitations/register',$this->signup($token,['password'=>'short','password_confirmation'=>'short']))->assertUnprocessable();
        $this->assertDatabaseCount('users',1);$this->assertNull(StaffInvitation::findOrFail($invite['id'])->accepted_at);
    }
    public function test_pending_invitation_can_be_revoked_and_then_reissued(): void
    {
        [$invite]=$this->issue();$this->postJson($this->path('/'.$invite['id'].'/revoke'),['version'=>1])->assertOk()->assertJsonPath('invitation.status','revoked');
        $this->postJson($this->path(),['email'=>'staff@example.com','role'=>'sales_staff','branch_ids'=>[]])->assertCreated();
    }
    public function test_expired_invitation_can_be_renewed_with_a_new_single_use_link(): void
    {
        [$invite,$token]=$this->issue();StaffInvitation::whereKey($invite['id'])->update(['expires_at'=>now()->subDay()]);
        $data=$this->postJson($this->path('/'.$invite['id'].'/resend'),['version'=>1])->assertOk()->assertJsonPath('invitation.status','pending')->json();
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$token])->assertStatus(410);
        $this->postJson('/api/v1/staff-invitations/preview',['token'=>$this->token($data['invite_url'])])->assertOk();
    }
    public function test_mail_submission_failure_preserves_pending_invitation_without_membership(): void
    {
        Notification::swap(new class { public function send($notifiables, $notification) { throw new \RuntimeException('Simulated mail outage'); } });
        $this->actingAs($this->owner)->postJson($this->path(),['email'=>'staff@example.com','role'=>'sales_staff','branch_ids'=>[]])->assertCreated()->assertJsonPath('invitation.delivery_status','failed');
        $this->assertDatabaseCount('staff_invitations',1);$this->assertDatabaseCount('business_memberships',1);
    }
}
