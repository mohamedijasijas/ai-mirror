<?php
namespace Tests\Feature\Mirror;
use App\Models\Business;
use App\Models\User;
use App\Models\CatalogueCategory as Category;
use App\Models\CatalogueProduct as Product;
use App\Models\CatalogueVariant as Variant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
class CatalogueTest extends MirrorTestCase
{
    private User $owner;private Business $shop;private Category $cat;
    protected function setUp(): void { parent::setUp();$this->owner=User::factory()->create();$this->shop=Business::create(['name'=>'DarlzzMart','currency'=>'LKR']);$this->shop->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);$this->cat=Category::create(['business_id'=>$this->shop->id,'name'=>'Dresses','code'=>'DRESS','status'=>'active']); }
    private function path(string $suffix='products'): string {return '/api/v1/businesses/'.$this->shop->id.'/catalogue/'.$suffix;}
    private function member(string $role): User {$u=User::factory()->create();$this->shop->members()->attach($u->id,['role'=>$role,'status'=>'active']);return $u;}
    private function variant(array $change=[]): array {return array_merge(['sku'=>'dress-m-pink','barcode'=>'0012345','size'=>'M','colour'=>'Pink','price'=>'2500.50','status'=>'active'],$change);}
    private function payload(array $change=[]): array {return array_merge(['name'=>'Everyday Dress','category_id'=>$this->cat->id,'description'=>'Soft cotton','brand'=>'Darlzz','garment_type'=>'dress','audience'=>'women','status'=>'active','variant'=>$this->variant()],$change);}
    private function create(array $change=[]): array {return $this->actingAs($this->owner)->postJson($this->path(),$this->payload($change))->assertCreated()->json();}
    private function edit(array $product,array $change=[]): array {return array_merge(array_intersect_key($product,array_flip(['name','category_id','description','brand','garment_type','audience','status','version'])),$change);}
    public function test_owner_creates_category_and_product_with_decimal_variant_and_normalized_codes(): void
    {
        $this->actingAs($this->owner)->postJson($this->path('categories'),['name'=>'Tops','code'=>' tops ','status'=>'active'])->assertCreated()->assertJsonPath('category.code','TOPS');
        $d=$this->create();$this->assertSame('DRESS-M-PINK',$d['variants'][0]['sku']);$this->assertSame('0012345',$d['variants'][0]['barcode']);$this->assertSame('2500.50',$d['variants'][0]['price']);$this->assertSame('LKR',$d['currency']);$this->assertDatabaseCount('catalogue_products',1);
    }
    public function test_guest_unverified_and_foreign_business_cannot_access_catalogue(): void
    {
        $this->getJson($this->path())->assertUnauthorized();$u=User::factory()->unverified()->create();$this->actingAs($u)->getJson($this->path())->assertForbidden();$u->forceFill(['email_verified_at'=>now()])->save();$this->actingAs($u)->getJson($this->path())->assertNotFound();
    }
    public function test_admin_can_manage_but_lower_roles_cannot_mutate(): void
    {
        $admin=$this->member('admin');$this->actingAs($admin)->postJson($this->path(),$this->payload())->assertCreated();
        foreach(['branch_manager','sales_staff'] as $role){$u=$this->member($role);$this->actingAs($u)->getJson($this->path())->assertOk()->assertJsonPath('can_manage',false);$this->postJson($this->path(),$this->payload())->assertForbidden();$this->postJson($this->path('categories'),['name'=>'Attack'])->assertForbidden();}
    }
    public function test_lower_roles_see_only_active_products_categories_and_variants(): void
    {
        $d=$this->create();$id=$d['product']['id'];Variant::create(['business_id'=>$this->shop->id,'product_id'=>$id]+$this->variant(['sku'=>'HIDDEN','barcode'=>'HIDDEN','status'=>'inactive']));
        $this->create(['name'=>'Draft','status'=>'draft','variant'=>$this->variant(['sku'=>'DRAFT','barcode'=>null])]);$this->create(['name'=>'Archived','status'=>'archived','variant'=>$this->variant(['sku'=>'ARCHIVE','barcode'=>null])]);
        $staff=$this->member('sales_staff');$this->actingAs($staff)->getJson($this->path().'?status=all')->assertOk()->assertJsonPath('total',1);
        $this->getJson($this->path('products/'.$id))->assertOk()->assertJsonCount(1,'variants');$this->getJson($this->path().'?q=HIDDEN')->assertOk()->assertJsonPath('total',0);
    }
    public function test_inactive_category_hides_existing_products_from_staff(): void
    {
        $d=$this->create();$this->cat->update(['status'=>'inactive']);$staff=$this->member('sales_staff');$this->actingAs($staff)->getJson($this->path())->assertOk()->assertJsonPath('total',0);$this->getJson($this->path('products/'.$d['product']['id']))->assertNotFound();$this->getJson($this->path('categories').'?status=all')->assertOk()->assertJsonPath('total',0);
        $this->actingAs($this->owner)->getJson($this->path())->assertOk()->assertJsonPath('total',1);
    }
    public function test_foreign_category_and_product_ids_cannot_be_used(): void
    {
        $other=Business::create(['name'=>'Foreign']);$cat=Category::create(['business_id'=>$other->id,'name'=>'Foreign','code'=>'FOREIGN','status'=>'active']);
        $this->actingAs($this->owner)->postJson($this->path(),$this->payload(['category_id'=>$cat->id]))->assertNotFound();$this->getJson($this->path().'?category_id='.$cat->id)->assertNotFound();$this->patchJson($this->path('categories/'.$cat->id),['name'=>'Attack','code'=>'X','status'=>'active','version'=>1])->assertNotFound();$this->assertDatabaseCount('catalogue_products',0);
    }
    public function test_tenant_and_price_escalation_fields_are_not_mass_assigned(): void
    {
        $other=Business::create(['name'=>'Other']);$d=$this->create(['business_id'=>$other->id,'version'=>99,'owner_id'=>999,'variant'=>$this->variant(['business_id'=>$other->id,'product_id'=>'forged','id'=>'forged','cost_price'=>'1'])]);
        $this->assertSame($this->shop->id,$d['product']['business_id']);$this->assertSame(1,$d['product']['version']);$this->assertSame($this->shop->id,$d['variants'][0]['business_id']);$this->assertSame($d['product']['id'],$d['variants'][0]['product_id']);$this->assertArrayNotHasKey('cost_price',$d['variants'][0]);
    }
    public function test_invalid_variant_rolls_back_product_creation(): void
    {
        $this->actingAs($this->owner)->postJson($this->path(),$this->payload(['variant'=>$this->variant(['sku'=>'bad space'])]))->assertUnprocessable();$this->assertDatabaseCount('catalogue_products',0);$this->assertDatabaseCount('catalogue_variants',0);
    }
    public function test_invalid_prices_are_rejected_without_records(): void
    {
        foreach(['-1','1.999','1e3','NaN','1000000000.00','1,000.00'] as $price)$this->actingAs($this->owner)->postJson($this->path(),$this->payload(['variant'=>$this->variant(['price'=>$price])]))->assertUnprocessable();$this->assertDatabaseCount('catalogue_products',0);
    }
    public function test_category_code_is_unique_case_insensitively_and_reserved_while_inactive(): void
    {
        $this->cat->update(['status'=>'inactive']);$this->actingAs($this->owner)->postJson($this->path('categories'),['name'=>'Duplicate','code'=>'dress','status'=>'active'])->assertConflict();
    }
    public function test_sku_and_barcode_duplicates_are_rejected_even_on_inactive_variants(): void
    {
        $d=$this->create(['status'=>'draft','variant'=>$this->variant(['status'=>'inactive'])]);
        $this->postJson($this->path(),$this->payload(['variant'=>$this->variant(['barcode'=>null])]))->assertConflict();$this->postJson($this->path(),$this->payload(['variant'=>$this->variant(['sku'=>'UNIQUE'])]))->assertConflict();$this->assertDatabaseCount('catalogue_products',1);
    }
    public function test_codes_can_be_reused_in_another_owned_business(): void
    {
        $this->create();$other=Business::create(['name'=>'Other']);$this->shop->members()->detach($this->owner->id);$other->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);$this->shop=$other;$this->cat=Category::create(['business_id'=>$other->id,'name'=>'Dresses','code'=>'DRESS','status'=>'active']);$this->create();$this->assertDatabaseCount('catalogue_variants',2);
    }
    public function test_active_product_requires_active_category_and_variant(): void
    {
        $this->cat->update(['status'=>'inactive']);$this->actingAs($this->owner)->postJson($this->path(),$this->payload())->assertUnprocessable();$this->cat->update(['status'=>'active']);$this->postJson($this->path(),$this->payload(['variant'=>$this->variant(['status'=>'inactive'])]))->assertUnprocessable();$this->assertDatabaseCount('catalogue_products',0);
    }
    public function test_draft_product_can_keep_inactive_category_and_be_published_later(): void
    {
        $this->cat->update(['status'=>'inactive']);$d=$this->create(['status'=>'draft']);$this->cat->update(['status'=>'active']);$this->patchJson($this->path('products/'.$d['product']['id']),$this->edit($d['product'],['status'=>'active']))->assertOk()->assertJsonPath('product.version',2);
    }
    public function test_product_update_uses_current_version_and_does_not_increment_for_unchanged_form(): void
    {
        $d=$this->create();$url=$this->path('products/'.$d['product']['id']);$this->patchJson($url,$this->edit($d['product']))->assertOk()->assertJsonPath('product.version',1);$this->patchJson($url,$this->edit($d['product'],['name'=>'Updated']))->assertOk()->assertJsonPath('product.version',2);$this->patchJson($url,$this->edit($d['product'],['name'=>'Stale']))->assertConflict();$this->assertDatabaseHas('catalogue_products',['id'=>$d['product']['id'],'name'=>'Updated']);
    }
    public function test_category_update_has_optimistic_version_and_noop_preservation(): void
    {
        $payload=['name'=>'Dresses','code'=>'DRESS','description'=>null,'status'=>'active','version'=>1];$this->actingAs($this->owner)->patchJson($this->path('categories/'.$this->cat->id),$payload)->assertOk()->assertJsonPath('category.version',1);$this->patchJson($this->path('categories/'.$this->cat->id),array_merge($payload,['name'=>'New']))->assertOk()->assertJsonPath('category.version',2);$this->patchJson($this->path('categories/'.$this->cat->id),$payload)->assertConflict();
    }
    public function test_variant_add_update_and_stale_product_version_conflict(): void
    {
        $d=$this->create();$url=$this->path('products/'.$d['product']['id'].'/variants');$new=$this->postJson($url,$this->variant(['sku'=>'NEW','barcode'=>null,'version'=>1]))->assertCreated()->assertJsonPath('product.version',2)->json();$id=collect($new['variants'])->firstWhere('sku','NEW')['id'];
        $this->patchJson($url.'/'.$id,$this->variant(['sku'=>'NEW','barcode'=>null,'price'=>'3000','version'=>2]))->assertOk()->assertJsonPath('product.version',3);$this->postJson($url,$this->variant(['sku'=>'STALE','barcode'=>null,'version'=>1]))->assertConflict();$this->assertDatabaseCount('catalogue_variants',2);
    }
    public function test_variant_noop_keeps_parent_version(): void
    {
        $d=$this->create();$this->patchJson($this->path('products/'.$d['product']['id'].'/variants/'.$d['variants'][0]['id']),$this->variant(['version'=>1]))->assertOk()->assertJsonPath('product.version',1);
    }
    public function test_last_active_variant_cannot_be_disabled_until_product_is_draft(): void
    {
        $d=$this->create();$url=$this->path('products/'.$d['product']['id']);$v=$url.'/variants/'.$d['variants'][0]['id'];$this->patchJson($v,$this->variant(['status'=>'inactive','version'=>1]))->assertUnprocessable();$this->assertDatabaseHas('catalogue_variants',['id'=>$d['variants'][0]['id'],'status'=>'active']);$this->patchJson($url,$this->edit($d['product'],['status'=>'draft']))->assertOk();$this->patchJson($v,$this->variant(['status'=>'inactive','version'=>2]))->assertOk();
    }
    public function test_variant_from_another_product_cannot_be_modified(): void
    {
        $a=$this->create();$b=$this->create(['variant'=>$this->variant(['sku'=>'SECOND','barcode'=>null])]);$this->patchJson($this->path('products/'.$a['product']['id'].'/variants/'.$b['variants'][0]['id']),$this->variant(['sku'=>'ATTACK','barcode'=>null,'version'=>1]))->assertNotFound();$this->assertDatabaseMissing('catalogue_variants',['sku'=>'ATTACK']);
    }
    public function test_search_pagination_category_filters_and_price_range(): void
    {
        $d=$this->create();$this->postJson($this->path('products/'.$d['product']['id'].'/variants'),$this->variant(['sku'=>'EXPENSIVE','barcode'=>null,'price'=>'3500','version'=>1]))->assertCreated();$this->getJson($this->path().'?q=expensive&category_id='.$this->cat->id)->assertOk()->assertJsonPath('total',1)->assertJsonPath('products.0.price_min','2500.50')->assertJsonPath('products.0.price_max','3500.00');
        for($i=0;$i<12;$i++)Product::create(array_diff_key($this->payload(['name'=>'Extra '.$i,'status'=>'draft']),['variant'=>1])+['business_id'=>$this->shop->id]);
        $this->getJson($this->path())->assertOk()->assertJsonPath('total',13)->assertJsonPath('last_page',2)->assertJsonCount(12,'products');$this->getJson($this->path().'?page=2')->assertOk()->assertJsonCount(1,'products');
    }
    public function test_revoked_membership_denies_previously_visible_catalogue(): void
    {
        $this->create();$u=$this->member('sales_staff');$this->actingAs($u)->getJson($this->path())->assertOk();$this->shop->members()->updateExistingPivot($u->id,['status'=>'inactive']);$this->getJson($this->path())->assertNotFound();
    }
    public function test_database_composite_key_blocks_cross_business_category(): void
    {
        $other=Business::create(['name'=>'Other']);$this->expectException(QueryException::class);DB::table('catalogue_products')->insert(['id'=>(string)\Illuminate\Support\Str::uuid(),'business_id'=>$other->id,'category_id'=>$this->cat->id,'name'=>'Attack','garment_type'=>'top','audience'=>'unisex','status'=>'draft']);
    }
    public function test_database_composite_key_blocks_cross_business_variant(): void
    {
        $d=$this->create();$other=Business::create(['name'=>'Other']);$this->expectException(QueryException::class);DB::table('catalogue_variants')->insert(['id'=>(string)\Illuminate\Support\Str::uuid(),'business_id'=>$other->id,'product_id'=>$d['product']['id'],'sku'=>'ATTACK','price'=>'1.00','status'=>'active']);
    }
    public function test_variant_limit_and_foreign_product_details_are_enforced(): void
    {
        $d=$this->create();$id=$d['product']['id'];
        for($i=1;$i<50;$i++)Variant::create(['business_id'=>$this->shop->id,'product_id'=>$id]+$this->variant(['sku'=>'SKU-'.$i,'barcode'=>null]));
        $this->postJson($this->path('products/'.$id.'/variants'),$this->variant(['sku'=>'LIMIT','barcode'=>null,'version'=>1]))->assertUnprocessable();$this->assertDatabaseCount('catalogue_variants',50);
        $other=Business::create(['name'=>'Other']);$other->members()->attach($this->owner->id,['role'=>'owner','status'=>'active']);
        $this->getJson('/api/v1/businesses/'.$other->id.'/catalogue/products/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/businesses/'.$other->id.'/catalogue/products/'.$id,$this->edit($d['product']))->assertNotFound();
    }
    public function test_staff_cannot_edit_products_categories_or_variants_and_archive_preserves_rows(): void
    {
        $d=$this->create();$u=$this->member('sales_staff');$this->actingAs($u);
        $this->patchJson($this->path('products/'.$d['product']['id']),$this->edit($d['product']))->assertForbidden();
        $this->patchJson($this->path('categories/'.$this->cat->id),['name'=>'Attack','code'=>'ATTACK','status'=>'active','version'=>1])->assertForbidden();
        $this->postJson($this->path('products/'.$d['product']['id'].'/variants'),$this->variant(['sku'=>'ATTACK','barcode'=>null,'version'=>1]))->assertForbidden();
        $this->patchJson($this->path('products/'.$d['product']['id'].'/variants/'.$d['variants'][0]['id']),$this->variant(['version'=>1]))->assertForbidden();
        $this->actingAs($this->owner)->patchJson($this->path('products/'.$d['product']['id']),$this->edit($d['product'],['status'=>'archived']))->assertOk();
        $this->assertDatabaseCount('catalogue_products',1);$this->assertDatabaseCount('catalogue_variants',1);
        $this->actingAs($u)->getJson($this->path('products/'.$d['product']['id']))->assertNotFound();
    }
}
