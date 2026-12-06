<?php
namespace Tests\Feature\Mirror;
use App\Models\Business;
use App\Models\User;
use App\Models\CatalogueCategory as Category;
use App\Models\CatalogueProduct as Product;
use App\Models\CatalogueVariant as Variant;
use App\Models\CatalogueImage as Image;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;
class ProductImagesTest extends MirrorTestCase
{
    private User $owner;private Business $shop;private Product $product;private Variant $variant;
    protected function setUp(): void
    {
        parent::setUp();Storage::fake('local');$this->owner=User::factory()->create();$this->shop=Business::create(['name'=>'Shop','currency'=>'LKR']);$this->shop->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);
        $cat=Category::create(['business_id'=>$this->shop->id,'name'=>'Tops','code'=>'TOP','status'=>'active']);$this->product=Product::create(['business_id'=>$this->shop->id,'category_id'=>$cat->id,'name'=>'Shirt','garment_type'=>'top','audience'=>'unisex','status'=>'active']);$this->variant=Variant::create(['business_id'=>$this->shop->id,'product_id'=>$this->product->id,'sku'=>'SHIRT-M','price'=>'2490.00','status'=>'active']);
    }
    private function path(string $suffix=''): string {return '/api/v1/businesses/'.$this->shop->id.'/catalogue/products/'.$this->product->id.'/images'.$suffix;}
    private function productPath(): string {return '/api/v1/businesses/'.$this->shop->id.'/catalogue/products/'.$this->product->id;}
    private function upload(array $changes=[]): array
    {
        $version=$this->product->fresh()->version;
        return $this->actingAs($this->owner)->postJson($this->path(),array_merge(['version'=>$version,'purpose'=>'gallery','view_angle'=>'front','alt_text'=>'Cotton shirt','image'=>UploadedFile::fake()->image('shirt.png',600,800)],$changes))->assertCreated()->json();
    }
    private function firstImage(array $d,string $purpose='gallery'): array {return collect($d['images'])->firstWhere('purpose',$purpose);}
    private function metadata(array $image,array $change=[]): array
    {
        $data=['version'=>$this->product->fresh()->version,'variant_id'=>$image['variant_id'],'alt_text'=>$image['alt_text'],'view_angle'=>$image['view_angle'],'make_cover'=>$image['is_cover']];
        if($image['purpose']==='ai_reference')$data+=['review_status'=>$image['review_status'],'review_note'=>$image['review_note']];return array_merge($data,$change);
    }
    private function member(string $role): User {$u=User::factory()->create();$this->shop->members()->attach($u->id,['role'=>$role,'status'=>'active']);return $u;}
    public function test_gallery_upload_is_private_normalized_and_first_photo_is_cover(): void
    {
        $d=$this->upload();$i=$this->firstImage($d);$this->assertSame(2,$d['product']['version']);$this->assertTrue($i['is_cover']);$this->assertSame(600,$i['width']);$this->assertArrayNotHasKey('path',$i);$row=Image::findOrFail($i['id']);Storage::disk('local')->assertExists($row->path);
        $this->get($i['url'])->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('X-Content-Type-Options','nosniff');$thumb=$this->get($i['thumbnail_url'])->assertOk()->streamedContent();$size=getimagesizefromstring($thumb);$this->assertSame(360,$size[0]);$this->assertSame(480,$size[1]);$this->assertStringStartsWith('catalogue-images/'.$this->shop->id.'/',$row->path);$this->assertStringNotContainsString('shirt.png',$row->path);
    }
    public function test_guest_unverified_foreign_member_and_lower_roles_cannot_upload(): void
    {
        $payload=['version'=>1,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('a.png',600,600)];$this->postJson($this->path(),$payload)->assertUnauthorized();
        $u=User::factory()->unverified()->create();$this->actingAs($u)->postJson($this->path(),$payload)->assertForbidden();$u->forceFill(['email_verified_at'=>now()])->save();$this->actingAs($u)->postJson($this->path(),$payload)->assertNotFound();
        foreach(['sales_staff','branch_manager'] as $role)$this->actingAs($this->member($role))->postJson($this->path(),$payload)->assertForbidden();$this->assertDatabaseCount('catalogue_images',0);
    }
    public function test_admin_can_upload_and_manage_images(): void
    {
        $u=$this->member('admin');$d=$this->actingAs($u)->postJson($this->path(),['version'=>1,'purpose'=>'gallery','view_angle'=>'back','image'=>UploadedFile::fake()->image('back.jpg',600,700)])->assertCreated()->json();$i=$d['images'][0];$this->patchJson($this->path('/'.$i['id']),$this->metadata($i,['alt_text'=>'Back']))->assertOk();
    }
    public function test_staff_can_read_gallery_but_never_ai_reference_bytes_or_metadata(): void
    {
        $a=$this->upload();$gallery=$this->firstImage($a);$b=$this->upload(['purpose'=>'ai_reference']);$reference=$this->firstImage($b,'ai_reference');$staff=$this->member('sales_staff');
        $this->actingAs($staff)->getJson($this->productPath())->assertOk()->assertJsonCount(1,'images')->assertJsonMissing(['id'=>$reference['id']])->assertJsonMissingPath('reviewed_reference_count');$this->get($gallery['url'])->assertOk();$this->getJson($reference['url'])->assertNotFound();$this->getJson($reference['thumbnail_url'])->assertNotFound();$this->patchJson($this->path('/'.$gallery['id']),$this->metadata($gallery))->assertForbidden();$this->deleteJson($this->path('/'.$gallery['id']),['version'=>3])->assertForbidden();$this->putJson($this->path('/order'),['version'=>3,'purpose'=>'gallery','image_ids'=>[$gallery['id']]])->assertForbidden();
    }
    public function test_inactive_variant_images_are_hidden_from_staff_and_cover_falls_back(): void
    {
        $a=$this->upload(['variant_id'=>$this->variant->id]);$cover=$a['images'][0];$b=$this->upload();$other=collect($b['images'])->firstWhere('variant_id',null);$this->variant->update(['status'=>'inactive']);$staff=$this->member('sales_staff');
        $this->actingAs($staff)->getJson($this->productPath())->assertOk()->assertJsonCount(1,'images');$this->getJson($cover['url'])->assertNotFound();$this->getJson('/api/v1/businesses/'.$this->shop->id.'/catalogue/products')->assertOk()->assertJsonPath('products.0.cover_image.id',$other['id']);
    }
    public function test_draft_archived_inactive_category_and_revoked_membership_block_file_reads(): void
    {
        $i=$this->upload()['images'][0];$u=$this->member('sales_staff');$this->actingAs($u)->get($i['url'])->assertOk();foreach(['draft','archived'] as $status){$this->product->update(['status'=>$status]);$this->getJson($i['url'])->assertNotFound();}$this->product->update(['status'=>'active']);Category::whereKey($this->product->category_id)->update(['status'=>'inactive']);$this->getJson($i['url'])->assertNotFound();Category::whereKey($this->product->category_id)->update(['status'=>'active']);$this->shop->members()->updateExistingPivot($u->id,['status'=>'inactive']);$this->getJson($i['url'])->assertNotFound();
    }
    public function test_foreign_product_or_image_identifiers_cannot_be_read_or_edited(): void
    {
        $i=$this->upload()['images'][0];$other=Business::create(['name'=>'Other']);$other->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);$path='/api/v1/businesses/'.$other->id.'/catalogue/products/'.$this->product->id.'/images/'.$i['id'];$this->getJson($path.'/file')->assertNotFound();$this->patchJson($path,$this->metadata($i))->assertNotFound();$this->deleteJson($path,['version'=>2])->assertNotFound();
    }
    public function test_foreign_or_inactive_variant_cannot_be_associated_and_tamper_fields_are_ignored(): void
    {
        $v=Variant::create(['business_id'=>$this->shop->id,'product_id'=>$this->product->id,'sku'=>'OFF','price'=>'1','status'=>'inactive']);$payload=['version'=>1,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('x.png',600,600),'variant_id'=>$v->id];$this->actingAs($this->owner)->postJson($this->path(),$payload)->assertUnprocessable();
        $otherProduct=$this->product->replicate();$otherProduct->save();$v->update(['product_id'=>$otherProduct->id,'status'=>'active']);$this->postJson($this->path(),$payload)->assertUnprocessable();$d=$this->upload(['path'=>'evil','business_id'=>'foreign','cover_slot'=>9,'width'=>1,'mime'=>'text/html']);$i=Image::findOrFail($d['images'][0]['id']);$this->assertSame($this->shop->id,$i->business_id);$this->assertSame(600,$i->width);$this->assertSame('image/png',$i->mime);$this->assertSame(1,$i->cover_slot);
    }
    public function test_invalid_svg_gif_corrupt_and_oversized_images_leave_no_records(): void
    {
        foreach([UploadedFile::fake()->createWithContent('x.svg','<svg/>'),UploadedFile::fake()->image('x.gif',600,600),UploadedFile::fake()->createWithContent('x.png','not an image'),UploadedFile::fake()->create('large.jpg',5121,'image/jpeg')] as $file)$this->actingAs($this->owner)->postJson($this->path(),['version'=>1,'purpose'=>'gallery','view_angle'=>'front','image'=>$file])->assertUnprocessable();$this->assertDatabaseCount('catalogue_images',0);$this->assertCount(0,Storage::disk('local')->allFiles());
    }
    public function test_dimensions_and_pixel_budget_are_enforced(): void
    {
        foreach([[255,600],[4097,300],[3000,3000]] as [$w,$h])$this->actingAs($this->owner)->postJson($this->path(),['version'=>1,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('large.png',$w,$h)])->assertUnprocessable();$this->assertDatabaseCount('catalogue_images',0);
    }
    public function test_jpeg_orientation_is_normalized_and_exif_comments_are_removed(): void
    {
        $im=imagecreatetruecolor(600,800);ob_start();imagejpeg($im);$jpeg=ob_get_clean();imagedestroy($im);
        $exif="Exif\0\0II\x2a\0\x08\0\0\0".pack('v',1).pack('vvVv',0x0112,3,1,6)."\0\0\0\0\0\0";
        $comment='PRIVATE_CAMERA_SENTINEL';$jpeg=substr($jpeg,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif."\xff\xfe".pack('n',strlen($comment)+2).$comment.substr($jpeg,2);
        $i=$this->upload(['image'=>UploadedFile::fake()->createWithContent('phone.jpg',$jpeg)])['images'][0];$row=Image::findOrFail($i['id']);$bytes=Storage::disk('local')->get($row->path);$this->assertSame(800,$i['width']);$this->assertSame(600,$i['height']);$this->assertStringNotContainsString('Exif',$bytes);$this->assertStringNotContainsString($comment,$bytes);
    }
    public function test_png_transparency_is_preserved(): void
    {
        $im=imagecreatetruecolor(600,600);imagealphablending($im,false);imagesavealpha($im,true);imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127));ob_start();imagepng($im);$png=ob_get_clean();imagedestroy($im);$i=$this->upload(['image'=>UploadedFile::fake()->createWithContent('alpha.png',$png)])['images'][0];$normalized=imagecreatefromstring(Storage::disk('local')->get(Image::findOrFail($i['id'])->path));$this->assertSame(127,(imagecolorat($normalized,0,0)>>24)&127);imagedestroy($normalized);
    }
    public function test_cover_switch_is_unique_and_ai_reference_cannot_be_cover(): void
    {
        $this->upload();$d=$this->upload();$second=$d['images'][1];$this->patchJson($this->path('/'.$second['id']),$this->metadata($second,['make_cover'=>true]))->assertOk();$this->assertSame(1,Image::where('cover_slot',1)->count());$this->assertSame($second['id'],Image::where('cover_slot',1)->first()->id);
        $r=$this->firstImage($this->upload(['purpose'=>'ai_reference']),'ai_reference');$this->patchJson($this->path('/'.$r['id']),$this->metadata($r,['make_cover'=>true]))->assertUnprocessable();
    }
    public function test_ai_reference_starts_pending_and_review_is_explicit_with_minimum_resolution(): void
    {
        $d=$this->upload(['purpose'=>'ai_reference']);$i=$this->firstImage($d,'ai_reference');$this->assertSame('pending',$i['review_status']);$this->assertSame(0,$d['reviewed_reference_count']);$this->patchJson($this->path('/'.$i['id']),$this->metadata($i,['review_status'=>'approved','review_note'=>'Clear garment']))->assertOk()->assertJsonPath('reviewed_reference_count',1);$reviewed=Image::findOrFail($i['id']);$this->assertSame($this->owner->id,$reviewed->reviewed_by);$this->assertNotNull($reviewed->reviewed_at);
        $small=$this->firstImage($this->upload(['purpose'=>'ai_reference','image'=>UploadedFile::fake()->image('small.png',300,300)]),'ai_reference');$small=Image::where('width',300)->first();$this->patchJson($this->path('/'.$small->id),['version'=>$this->product->fresh()->version,'variant_id'=>null,'alt_text'=>null,'view_angle'=>'front','make_cover'=>false,'review_status'=>'approved'])->assertUnprocessable();
    }
    public function test_changing_reviewed_reference_variant_or_view_resets_review(): void
    {
        $i=$this->firstImage($this->upload(['purpose'=>'ai_reference']),'ai_reference');$d=$this->patchJson($this->path('/'.$i['id']),$this->metadata($i,['review_status'=>'approved']))->assertOk()->json();$i=$this->firstImage($d,'ai_reference');$this->patchJson($this->path('/'.$i['id']),$this->metadata($i,['variant_id'=>$this->variant->id]))->assertOk()->assertJsonPath('reviewed_reference_count',0)->assertJsonPath('images.0.review_status','pending');$this->assertNull(Image::findOrFail($i['id'])->reviewed_at);
    }
    public function test_client_cannot_upload_preapproved_reference_or_edit_its_purpose(): void
    {
        $this->actingAs($this->owner)->postJson($this->path(),['version'=>1,'purpose'=>'ai_reference','view_angle'=>'front','review_status'=>'approved','image'=>UploadedFile::fake()->image('a.png',600,600)])->assertUnprocessable();$i=$this->upload()['images'][0];$this->patchJson($this->path('/'.$i['id']),$this->metadata($i,['purpose'=>'ai_reference','path'=>'evil']))->assertOk();$this->assertDatabaseHas('catalogue_images',['id'=>$i['id'],'purpose'=>'gallery']);
    }
    public function test_stale_image_changes_and_uploads_do_not_overwrite_or_leave_files(): void
    {
        $i=$this->upload()['images'][0];$payload=$this->metadata($i,['version'=>1,'alt_text'=>'Stale']);$this->patchJson($this->path('/'.$i['id']),$payload)->assertConflict();$this->deleteJson($this->path('/'.$i['id']),['version'=>1])->assertConflict();$this->postJson($this->path(),['version'=>1,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('stale.png',600,600)])->assertConflict();$this->assertDatabaseCount('catalogue_images',1);$this->assertCount(2,Storage::disk('local')->allFiles());
    }
    public function test_unchanged_metadata_keeps_product_version(): void
    {
        $i=$this->upload()['images'][0];$this->patchJson($this->path('/'.$i['id']),$this->metadata($i))->assertOk()->assertJsonPath('product.version',2);
    }
    public function test_reorder_requires_complete_same_purpose_ids_and_current_version(): void
    {
        $this->upload();$d=$this->upload();$ids=array_column($d['images'],'id');$this->putJson($this->path('/order'),['version'=>3,'purpose'=>'gallery','image_ids'=>[$ids[0]]])->assertUnprocessable();$this->putJson($this->path('/order'),['version'=>3,'purpose'=>'gallery','image_ids'=>[$ids[0],$ids[0]]])->assertUnprocessable();$this->putJson($this->path('/order'),['version'=>3,'purpose'=>'gallery','image_ids'=>array_reverse($ids)])->assertOk()->assertJsonPath('images.0.id',$ids[1])->assertJsonPath('product.version',4);$this->putJson($this->path('/order'),['version'=>3,'purpose'=>'gallery','image_ids'=>$ids])->assertConflict();
    }
    public function test_limits_are_separate_and_deleted_images_do_not_use_slots(): void
    {
        for($i=0;$i<6;$i++)$this->upload(['purpose'=>'ai_reference']);$this->postJson($this->path(),['version'=>7,'purpose'=>'ai_reference','view_angle'=>'front','image'=>UploadedFile::fake()->image('limit.png',600,600)])->assertUnprocessable();$this->upload();$this->assertDatabaseCount('catalogue_images',7);
    }
    public function test_removal_revokes_bytes_reassigns_cover_and_keeps_product(): void
    {
        $this->upload();$d=$this->upload();$first=$d['images'][0];$second=$d['images'][1];$path=Image::findOrFail($first['id'])->path;$this->deleteJson($this->path('/'.$first['id']),['version'=>3])->assertOk()->assertJsonPath('images.0.id',$second['id'])->assertJsonPath('images.0.is_cover',true);$this->getJson($first['url'])->assertNotFound();Storage::disk('local')->assertMissing($path);$this->assertSoftDeleted('catalogue_images',['id'=>$first['id']]);$this->assertDatabaseHas('catalogue_products',['id'=>$this->product->id]);$this->assertNull(Image::withTrashed()->find($first['id'])->path);
    }
    public function test_storage_failure_rolls_back_image_and_product_version(): void
    {
        $manager=Storage::getFacadeRoot();$disk=\Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);$disk->shouldReceive('put')->once()->andReturn(false);$disk->shouldReceive('delete')->once()->andReturn(true);Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        try{$this->actingAs($this->owner)->postJson($this->path(),['version'=>1,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('a.png',600,600)])->assertStatus(500);$this->assertDatabaseCount('catalogue_images',0);$this->assertSame(1,$this->product->fresh()->version);}finally{Storage::swap($manager);}
    }
    public function test_failed_byte_deletion_is_retried_by_purge_command(): void
    {
        $i=$this->upload()['images'][0];$row=Image::findOrFail($i['id']);$manager=Storage::getFacadeRoot();$disk=\Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);$disk->shouldReceive('exists')->once()->andReturn(true);$disk->shouldReceive('delete')->once()->andReturn(false);Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        try{$this->deleteJson($this->path('/'.$i['id']),['version'=>2])->assertOk();}finally{Storage::swap($manager);}
        $this->assertNotNull(Image::withTrashed()->find($i['id'])->path);$this->artisan('mirror:purge-product-images')->assertSuccessful();Storage::disk('local')->assertMissing($row->path);$this->assertNull(Image::withTrashed()->find($i['id'])->path);
    }
    public function test_old_orphan_cleanup_preserves_current_files(): void
    {
        $i=$this->upload()['images'][0];$active=Image::findOrFail($i['id'])->path;$orphan='catalogue-images/'.$this->shop->id.'/'.$this->product->id.'/'.Str::uuid().'.png';$fresh='catalogue-images/'.$this->shop->id.'/'.$this->product->id.'/'.Str::uuid().'.png';Storage::disk('local')->put($orphan,'orphan');Storage::disk('local')->put($fresh,'fresh');touch(Storage::disk('local')->path($orphan),now()->subDays(2)->timestamp);touch(Storage::disk('local')->path($active),now()->subDays(2)->timestamp);$this->artisan('mirror:purge-product-images --orphans')->assertSuccessful();Storage::disk('local')->assertMissing($orphan);Storage::disk('local')->assertExists($active);Storage::disk('local')->assertExists($fresh);
    }
    public function test_database_rejects_image_variant_from_another_product(): void
    {
        $other=$this->product->replicate();$other->save();$this->expectException(QueryException::class);DB::table('catalogue_images')->insert(['id'=>(string)Str::uuid(),'business_id'=>$this->shop->id,'product_id'=>$other->id,'variant_id'=>$this->variant->id,'purpose'=>'gallery','mime'=>'image/png','width'=>600,'height'=>600,'bytes'=>1]);
    }
    public function test_gallery_limit_releases_a_slot_after_removal(): void
    {
        $first=null;for($i=0;$i<12;$i++){$d=$this->upload();$first??=$d['images'][0];}
        $this->postJson($this->path(),['version'=>13,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('extra.png',600,600)])->assertUnprocessable();
        $this->deleteJson($this->path('/'.$first['id']),['version'=>13])->assertOk();$this->upload();$this->assertSame(12,Image::count());$this->assertSame(13,Image::withTrashed()->count());
    }
    public function test_webp_is_normalized_to_png_and_database_failure_cleans_written_bytes(): void
    {
        $im=imagecreatetruecolor(600,600);ob_start();imagewebp($im);$webp=ob_get_clean();imagedestroy($im);$d=$this->upload(['image'=>UploadedFile::fake()->createWithContent('garment.webp',$webp)]);$row=Image::findOrFail($d['images'][0]['id']);$this->assertSame('image/png',$row->mime);
        $files=Storage::disk('local')->allFiles();Image::creating(function(){throw new \RuntimeException('Simulated database failure');});
        try{$this->postJson($this->path(),['version'=>2,'purpose'=>'gallery','view_angle'=>'front','image'=>UploadedFile::fake()->image('failed.png',600,600)])->assertStatus(500);}finally{Image::flushEventListeners();}
        $this->assertSame($files,Storage::disk('local')->allFiles());$this->assertSame(1,Image::count());$this->assertSame(2,$this->product->fresh()->version);
    }
}
