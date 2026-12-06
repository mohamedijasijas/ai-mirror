<?php
namespace Tests\Feature\Mirror;
use App\Models\{Business,Branch,User,PrivateMediaSession,BusinessPlan};
use App\Support\PrivateMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;

class PrivateMediaTest extends MirrorTestCase
{
    private User $owner;private Business $shop;private Branch $branch;
    protected function setUp(): void
    {
        parent::setUp();Storage::fake(PrivateMedia::DISK);
        $this->owner=User::factory()->create();$this->shop=Business::create(['name'=>'Private shop','currency'=>'LKR']);
        $this->shop->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);
        $this->branch=$this->makeBranch($this->shop);$this->actingAs($this->owner);
    }
    private function makeBranch(Business $shop): Branch {$b=new Branch(['name'=>'Private branch','code'=>(string)Str::uuid(),'status'=>'active','address'=>'Test address','opening_hours'=>[],'timezone'=>'Asia/Colombo']);$b->business_id=$shop->id;$b->save();return $b;}
    private function path(string $suffix=''): string {return '/api/v1/businesses/'.$this->shop->id.'/branches/'.$this->branch->id.'/private-media'.$suffix;}
    private function consent(array $changes=[]): array {return array_replace(['request_id'=>(string)Str::uuid(),'policy_version'=>config('private-media.policy_version'),'consent_locale'=>'en','customer_agreed'=>true,'adult_confirmed'=>true,'recorder_confirmed'=>true],$changes);}
    private function create(array $changes=[]): array {return $this->postJson($this->path(),$this->consent($changes))->assertCreated()->json('session');}
    private function photo(array $row): array {return $this->post($this->path('/'.$row['id'].'/photo'),['version'=>$row['version'],'image'=>UploadedFile::fake()->image('private.jpg',600,800)],['Accept'=>'application/json'])->assertCreated()->json('session');}
    private function staff(string $role='sales_staff',bool $assigned=true): User {$u=User::factory()->create();$this->shop->members()->attach($u->id,['role'=>$role,'status'=>'active']);if($assigned)DB::table('branch_memberships')->insert(['business_id'=>$this->shop->id,'branch_id'=>$this->branch->id,'user_id'=>$u->id,'created_at'=>now(),'updated_at'=>now()]);return $u;}

    public function test_consent_is_server_timestamped_versioned_and_has_no_customer_identity_fields(): void
    {
        $this->freezeTime();$row=$this->create();$stored=PrivateMediaSession::findOrFail($row['id']);
        $this->assertSame($this->owner->id,$stored->recorded_by);$this->assertTrue($stored->expires_at->getTimestamp()===now()->addDay()->getTimestamp());
        $this->assertSame(hash('sha256',$stored->consent_text),$stored->consent_hash);$this->assertSame('staff_attestation',$row['consent_method']);
        $this->assertArrayNotHasKey('path',$row);$this->assertArrayNotHasKey('request_hash',$row);$this->assertSame(1,$row['version']);
    }
    public function test_each_explicit_consent_confirmation_is_required(): void
    {
        foreach(['customer_agreed','adult_confirmed','recorder_confirmed'] as $key){$this->postJson($this->path(),$this->consent([$key=>false]))->assertUnprocessable();}
        $this->assertDatabaseCount('private_media_sessions',0);
    }
    public function test_expiry_actor_and_file_paths_cannot_be_forged(): void
    {
        foreach(['recorded_by'=>123,'expires_at'=>'2099-01-01','consented_at'=>'2000-01-01','path'=>'public/face.jpg'] as $key=>$value)$this->postJson($this->path(),$this->consent([$key=>$value]))->assertUnprocessable();
        $this->assertDatabaseCount('private_media_sessions',0);
    }
    public function test_policy_locales_are_explicit_and_snapshot_never_changes_with_interface_language(): void
    {
        foreach(['en','ta','si'] as $locale){$this->getJson('/api/v1/businesses/'.$this->shop->id.'/private-media-policy?locale='.$locale)->assertOk()->assertJsonPath('policy.locale',$locale)->assertJsonPath('policy.text',config('private-media.notices.'.$locale));}
        $row=$this->create(['consent_locale'=>'ta']);$this->withHeader('Accept-Language','si')->getJson($this->path('/'.$row['id']))->assertOk()->assertJsonPath('session.consent_text',config('private-media.notices.ta'));
        $this->getJson('/api/v1/businesses/'.$this->shop->id.'/private-media-policy?locale=xx')->assertUnprocessable();
    }
    public function test_stale_policy_and_config_retention_drift_fail_closed(): void
    {
        $this->postJson($this->path(),$this->consent(['policy_version'=>'old']))->assertConflict();
        config(['private-media.retention_hours'=>48]);$this->postJson($this->path(),$this->consent())->assertStatus(503);$this->assertDatabaseCount('private_media_sessions',0);
    }
    public function test_create_retry_does_not_extend_or_reactivate_consent(): void
    {
        $d=$this->consent();$row=$this->postJson($this->path(),$d)->assertCreated()->json('session');$this->travel(2)->hours();
        $this->postJson($this->path(),$d)->assertOk()->assertJsonPath('replayed',true)->assertJsonPath('session.expires_at',$row['expires_at']);
        $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>1,'action'=>'withdraw'])->assertOk();
        $this->postJson($this->path(),$d)->assertOk()->assertJsonPath('session.status','withdrawn');$this->assertDatabaseCount('private_media_sessions',1);
        $this->postJson($this->path(),array_replace($d,['consent_locale'=>'ta']))->assertConflict();
    }
    public function test_photo_is_normalized_private_and_authenticated_with_no_cache(): void
    {
        $row=$this->photo($this->create());$stored=PrivateMediaSession::findOrFail($row['id']);Storage::disk(PrivateMedia::DISK)->assertExists($stored->path);
        $this->assertStringNotContainsString('private.jpg',$stored->path);$this->assertSame('image/jpeg',$stored->mime);
        $this->get($row['photo_url'])->assertOk()->assertHeader('Content-Type','image/jpeg')->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertStringContainsString('no-store',$this->get($row['photo_url'])->headers->get('Cache-Control'));
        $this->app['auth']->forgetGuards();$this->getJson($row['photo_url'])->assertUnauthorized();
    }
    public function test_reencoding_removes_trailing_uploaded_metadata(): void
    {
        $row=$this->create();$file=UploadedFile::fake()->image('customer.jpg',600,800);file_put_contents($file->getRealPath(),'PRIVATE_METADATA',FILE_APPEND);
        $this->post($this->path('/'.$row['id'].'/photo'),['version'=>1,'image'=>$file],['Accept'=>'application/json'])->assertCreated();
        $stored=PrivateMediaSession::find($row['id']);$this->assertStringNotContainsString('PRIVATE_METADATA',Storage::disk(PrivateMedia::DISK)->get($stored->path));
    }
    public function test_svg_gif_and_excessive_dimensions_are_rejected(): void
    {
        $row=$this->create();foreach([UploadedFile::fake()->createWithContent('face.svg','<svg xmlns="http://www.w3.org/2000/svg"/>'),UploadedFile::fake()->image('face.gif',600,800),UploadedFile::fake()->image('face.png',100,100)] as $file)$this->post($this->path('/'.$row['id'].'/photo'),['version'=>1,'image'=>$file],['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertEmpty(Storage::disk(PrivateMedia::DISK)->allFiles());
    }
    public function test_one_photo_per_consent_and_stale_versions_do_not_overwrite(): void
    {
        $row=$this->photo($this->create());$this->post($this->path('/'.$row['id'].'/photo'),['version'=>1,'image'=>UploadedFile::fake()->image('other.jpg',600,800)],['Accept'=>'application/json'])->assertConflict();
        $this->post($this->path('/'.$row['id'].'/photo'),['version'=>2,'image'=>UploadedFile::fake()->image('other.jpg',600,800)],['Accept'=>'application/json'])->assertConflict();$this->assertCount(1,Storage::disk(PrivateMedia::DISK)->allFiles());
    }
    public function test_staff_can_only_read_upload_and_delete_own_records_in_assigned_branches(): void
    {
        $ownerRow=$this->photo($this->create());$staff=$this->staff();$this->actingAs($staff);$own=$this->photo($this->create());
        $this->getJson($this->path())->assertOk()->assertJsonPath('total',1)->assertJsonPath('sessions.0.id',$own['id']);
        $this->getJson($ownerRow['photo_url'])->assertNotFound();$this->getJson($this->path('/'.$ownerRow['id']))->assertNotFound();
        $this->postJson($this->path('/'.$ownerRow['id'].'/remove'),['version'=>2,'action'=>'delete'])->assertNotFound();
        $this->actingAs($this->owner)->getJson($own['photo_url'])->assertOk();
    }
    public function test_unassigned_manager_cannot_access_and_admin_can_manage_staff_records(): void
    {
        $this->actingAs($this->staff());$row=$this->photo($this->create());
        $this->actingAs($this->staff('branch_manager',false))->getJson($row['photo_url'])->assertNotFound();
        $this->actingAs($this->staff('admin',false))->getJson($row['photo_url'])->assertOk();
        $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>2,'action'=>'delete'])->assertOk()->assertJsonPath('session.status','deleted');
    }
    public function test_revoked_membership_or_branch_assignment_blocks_existing_photo_url(): void
    {
        $staff=$this->staff();$this->actingAs($staff);$row=$this->photo($this->create());
        DB::table('branch_memberships')->where('user_id',$staff->id)->delete();$this->getJson($row['photo_url'])->assertNotFound();
        $this->shop->members()->updateExistingPivot($staff->id,['status'=>'revoked']);$this->getJson($this->path())->assertNotFound();
    }
    public function test_foreign_business_branch_and_session_ids_never_resolve(): void
    {
        $row=$this->photo($this->create());$other=Business::create(['name'=>'Foreign']);$foreign=$this->makeBranch($other);
        $this->getJson(str_replace($this->branch->id,$foreign->id,$row['photo_url']))->assertNotFound();
        $this->getJson(str_replace($this->shop->id,$other->id,$row['photo_url']))->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson($row['photo_url'])->assertNotFound();
    }
    public function test_inactive_branch_blocks_new_consent_and_upload_but_owner_can_delete(): void
    {
        $row=$this->create();$this->branch->update(['status'=>'inactive']);$this->postJson($this->path(),$this->consent())->assertConflict();
        $this->post($this->path('/'.$row['id'].'/photo'),['version'=>1,'image'=>UploadedFile::fake()->image('face.jpg',600,800)],['Accept'=>'application/json'])->assertConflict();
        $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>1,'action'=>'delete'])->assertOk();
    }
    public function test_expiry_blocks_reads_and_upload_before_cleanup_runs(): void
    {
        $this->freezeTime();$row=$this->photo($this->create());$stored=PrivateMediaSession::find($row['id']);$this->travel(24)->hours();
        $this->getJson($row['photo_url'])->assertStatus(410);$this->getJson($this->path('/'.$row['id']))->assertJsonPath('session.photo_url',null)->assertJsonPath('session.status','expired');
        Storage::disk(PrivateMedia::DISK)->assertExists($stored->path);$this->artisan('mirror:purge-private-media')->assertSuccessful();Storage::disk(PrivateMedia::DISK)->assertMissing($stored->path);
    }
    public function test_withdrawal_blocks_photo_immediately_and_purges_without_changing_consent_snapshot(): void
    {
        $row=$this->photo($this->create());$stored=PrivateMediaSession::find($row['id']);
        $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>2,'action'=>'withdraw'])->assertOk()->assertJsonPath('session.status','withdrawn')->assertJsonPath('session.cleanup_pending',false);
        $this->getJson($row['photo_url'])->assertStatus(410);Storage::disk(PrivateMedia::DISK)->assertMissing($stored->path);
        $this->assertSame($stored->consent_text,$stored->fresh()->consent_text);$this->assertNotNull($stored->fresh()->withdrawn_at);
        $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>2,'action'=>'withdraw'])->assertOk();
    }
    public function test_failed_physical_deletion_stays_blocked_and_cleanup_retries(): void
    {
        $row=$this->photo($this->create());$stored=PrivateMediaSession::find($row['id']);$manager=Storage::getFacadeRoot();
        $bad=\Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);$bad->shouldReceive('exists')->andReturn(true);$bad->shouldReceive('delete')->andReturn(false);
        try {Storage::shouldReceive('disk')->with(PrivateMedia::DISK)->andReturn($bad);
            $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>2,'action'=>'withdraw'])->assertOk()->assertJsonPath('session.cleanup_pending',true);
            $this->getJson($row['photo_url'])->assertStatus(410);$this->assertSame($stored->path,$stored->fresh()->path);
            $this->artisan('mirror:purge-private-media')->assertFailed();
        } finally {Storage::swap($manager);}
        $this->artisan('mirror:purge-private-media')->assertSuccessful();Storage::disk(PrivateMedia::DISK)->assertMissing($stored->path);$this->assertNull($stored->fresh()->path);
    }
    public function test_plan_expiry_blocks_new_uploads_but_keeps_privacy_recovery_available(): void
    {
        $row=$this->photo($this->create());$empty=$this->create();BusinessPlan::where('business_id',$this->shop->id)->update(['status'=>'paused']);
        $this->postJson($this->path(),$this->consent())->assertForbidden();
        $this->post($this->path('/'.$empty['id'].'/photo'),['version'=>1,'image'=>UploadedFile::fake()->image('face.jpg',600,800)],['Accept'=>'application/json'])->assertForbidden();
        $this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>2,'action'=>'withdraw'])->assertOk();
    }
    public function test_active_business_limit_does_not_leave_partial_consent(): void
    {
        config(['private-media.active_limit'=>1]);$this->create();$this->postJson($this->path(),$this->consent())->assertUnprocessable();$this->assertDatabaseCount('private_media_sessions',1);
    }
    public function test_upload_database_failure_cleans_written_bytes(): void
    {
        $row=$this->create();PrivateMediaSession::updating(fn()=>throw new \RuntimeException('Injected write failure'));
        $this->post($this->path('/'.$row['id'].'/photo'),['version'=>1,'image'=>UploadedFile::fake()->image('face.jpg',600,800)],['Accept'=>'application/json'])->assertStatus(500);
        PrivateMediaSession::flushEventListeners();$this->assertEmpty(Storage::disk(PrivateMedia::DISK)->allFiles());$this->assertNull(PrivateMediaSession::find($row['id'])->path);
    }
    public function test_list_filters_and_cleanup_batch_are_bounded(): void
    {
        $this->create();$this->create();$this->travel(25)->hours();$this->getJson($this->path('?status=active'))->assertJsonPath('total',0);$this->getJson($this->path('?status=unavailable'))->assertJsonPath('total',2);
        $this->artisan('mirror:purge-private-media',['--limit'=>1])->assertSuccessful();$this->assertSame(1,PrivateMediaSession::whereNotNull('purged_at')->count());
        $this->artisan('mirror:purge-private-media',['--limit'=>0])->assertFailed();$this->getJson($this->path('?status=forged'))->assertUnprocessable();
    }
    public function test_database_rejects_cross_business_branch_link(): void
    {
        $row=$this->create();$other=Business::create(['name'=>'Other']);$foreign=$this->makeBranch($other);
        $this->expectException(QueryException::class);DB::table('private_media_sessions')->where('id',$row['id'])->update(['branch_id'=>$foreign->id]);
    }
    public function test_unverified_account_cannot_read_or_create_media(): void
    {
        $u=User::factory()->unverified()->create();$this->shop->members()->attach($u->id,['role'=>'admin','status'=>'active']);$this->actingAs($u)->getJson($this->path())->assertForbidden();$this->postJson($this->path(),$this->consent())->assertForbidden();
    }
    public function test_stale_removal_never_deletes_a_newly_uploaded_photo(): void
    {
        $row=$this->photo($this->create());$this->postJson($this->path('/'.$row['id'].'/remove'),['version'=>1,'action'=>'delete'])->assertConflict();
        $this->get($row['photo_url'])->assertOk();$this->assertCount(1,Storage::disk(PrivateMedia::DISK)->allFiles());
    }
    public function test_paginated_records_never_expose_storage_or_consent_hashes(): void
    {
        for($i=0;$i<22;$i++){$this->create();$this->travel(61)->seconds();}
        $data=$this->getJson($this->path())->assertOk()->assertJsonPath('total',22)->assertJsonPath('last_page',2)->json();
        $this->assertCount(20,$data['sessions']);
        foreach(['path','request_id','request_hash','consent_hash','consent_text','recorded_by'] as $field)$this->assertArrayNotHasKey($field,$data['sessions'][0]);
    }
    public function test_unknown_role_fails_closed_even_with_branch_assignment(): void
    {
        $u=$this->staff('unknown');$this->actingAs($u)->getJson($this->path())->assertForbidden();$this->postJson($this->path(),$this->consent())->assertForbidden();
    }
    public function test_orphan_cleanup_keeps_live_referenced_files_and_removes_only_old_unreferenced_files(): void
    {
        $row=$this->photo($this->create());$live=PrivateMediaSession::find($row['id'])->path;
        $disk=Storage::disk(PrivateMedia::DISK);$orphan=$this->shop->id.'/'.Str::uuid().'/'.Str::uuid().'.jpg';$recent=$this->shop->id.'/'.Str::uuid().'/'.Str::uuid().'.jpg';
        $disk->put($orphan,'old orphan');touch($disk->path($orphan),now()->subDays(2)->timestamp);$disk->put($recent,'recent upload');
        $this->artisan('mirror:purge-private-media',['--orphans'=>true])->assertSuccessful();$disk->assertMissing($orphan);$disk->assertExists($recent);$disk->assertExists($live);
    }

    public function test_capture_requests_are_rate_limited_without_duplicate_consent(): void
    {
        $d=$this->consent();$this->postJson($this->path(),$d)->assertCreated();
        for($i=0;$i<9;$i++)$this->postJson($this->path(),$d)->assertOk();
        $this->postJson($this->path(),$d)->assertStatus(429);$this->assertDatabaseCount('private_media_sessions',1);
    }

    public function test_cleanup_is_registered_every_fifteen_minutes_with_overlap_protection(): void
    {
        $events=app(\Illuminate\Console\Scheduling\Schedule::class)->events();
        $event=collect($events)->first(fn($e)=>str_contains($e->command??'','mirror:purge-private-media'));
        $this->assertNotNull($event);$this->assertSame('*/15 * * * *',$event->expression);$this->assertTrue($event->withoutOverlapping);
    }

}
