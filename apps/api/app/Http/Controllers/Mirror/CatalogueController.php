<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\CatalogueCategory;
use App\Models\CatalogueProduct;
use App\Models\CatalogueVariant;
use App\Support\Catalogue;
use App\Support\ProductImages;
use App\Support\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class CatalogueController extends Controller
{
    private function clean(Request $r,array $keys): void { foreach($keys as $key)if(is_string($r->input($key)))$r->merge([$key=>Str::upper(trim($r->input($key)))]); }
    private function categoryData(Request $r,bool $update): array
    {
        $this->clean($r,['code']);return $r->validate(['name'=>['required','string','max:120'],'code'=>['required','string','max:32','regex:/^[A-Z0-9][A-Z0-9_-]*$/'],'description'=>['nullable','string','max:500'],'status'=>['required',Rule::in(['active','inactive'])]]+($update?['version'=>['required','integer','min:1']]:[]));
    }
    private function productData(Request $r,bool $update): array
    {
        return $r->validate(['name'=>['required','string','max:160'],'category_id'=>['required','uuid'],'description'=>['nullable','string','max:2000'],'brand'=>['nullable','string','max:100'],'garment_type'=>['required',Rule::in(['top','bottom','dress','saree','outerwear','accessory','other'])],'audience'=>['required',Rule::in(['women','men','unisex','kids'])],'status'=>['required',Rule::in(['draft','active','archived'])]]+($update?['version'=>['required','integer','min:1']]:[]));
    }
    private function variantData(Request $r): array
    {
        $this->clean($r,['sku','barcode']);return $r->validate(['sku'=>['required','string','max:64','regex:/^[A-Z0-9][A-Z0-9._-]*$/'],'barcode'=>['nullable','string','max:64','regex:/^[A-Z0-9][A-Z0-9._-]*$/'],'size'=>['nullable','string','max:40'],'colour'=>['nullable','string','max:60'],'price'=>['required','regex:/^\d{1,9}(\.\d{1,2})?$/'],'status'=>['required',Rule::in(['active','inactive'])],'version'=>['required','integer','min:1']]);
    }
    public function categories(Request $r,string $business)
    {
        $manage=Catalogue::manage($r,$business);$f=$r->validate(['q'=>['nullable','string','max:100'],'status'=>['nullable',Rule::in(['all','active','inactive'])]]);
        $q=CatalogueCategory::where('business_id',$business);if(!$manage)$q->where('status','active');elseif(($f['status']??'all')!=='all')$q->where('status',$f['status']);
        if(!empty($f['q']))$q->where(fn($q)=>$q->where('name','like','%'.$f['q'].'%')->orWhere('code','like','%'.$f['q'].'%'));
        $page=$q->orderBy('name')->orderBy('id')->paginate(30);
        return response()->json(['categories'=>$page->items(),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total(),'can_manage'=>$manage]);
    }
    public function createCategory(Request $r,string $business)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$data=$this->categoryData($r,false);
        return DB::transaction(function()use($r,$business,$data){Catalogue::lock($r,$business);abort_if(CatalogueCategory::where('business_id',$business)->where('code',$data['code'])->exists(),409,'Category code already exists in this business.');\App\Support\Entitlements::writable($business);$item=CatalogueCategory::create($data+['business_id'=>$business]);return response()->json(['category'=>$item->fresh()],201);},3);
    }
    public function updateCategory(Request $r,string $business,string $category)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$data=$this->categoryData($r,true);$version=(int)$data['version'];unset($data['version']);
        return DB::transaction(function()use($r,$business,$category,$data,$version){Catalogue::lock($r,$business);$item=CatalogueCategory::where('business_id',$business)->whereKey($category)->lockForUpdate()->firstOrFail();Catalogue::version($item,$version);abort_if(CatalogueCategory::where('business_id',$business)->where('code',$data['code'])->where('id','!=',$category)->exists(),409,'Category code already exists in this business.');$item->fill($data);if($item->isDirty()){$item->version++;$item->save();}return response()->json(['category'=>$item->fresh()]);},3);
    }
    public function index(Request $r,string $business)
    {
        $manage=Catalogue::manage($r,$business);$workspace=WorkspaceAccess::business($r,$business,'catalogue.view');$f=$r->validate(['q'=>['nullable','string','max:100'],'status'=>['nullable',Rule::in(['all','draft','active','archived'])],'category_id'=>['nullable','uuid']]);
        $q=CatalogueProduct::where('business_id',$business);
        if(!$manage)$q->where('status','active')->whereIn('category_id',CatalogueCategory::where('business_id',$business)->where('status','active')->select('id'));
        elseif(($f['status']??'all')!=='all')$q->where('status',$f['status']);
        if(!empty($f['category_id'])){Catalogue::category($business,$f['category_id']);$q->where('category_id',$f['category_id']);}
        if(!empty($f['q'])){$term='%'.$f['q'].'%';$q->where(fn($q)=>$q->where('name','like',$term)->orWhere('brand','like',$term)->orWhereIn('id',CatalogueVariant::where('business_id',$business)->when(!$manage,fn($v)=>$v->where('status','active'))->where(fn($v)=>$v->where('sku','like',$term)->orWhere('barcode','like',$term))->select('product_id')));}
        $page=$q->orderByDesc('updated_at')->orderBy('id')->paginate(12);$items=$page->getCollection();$categories=CatalogueCategory::where('business_id',$business)->whereIn('id',$items->pluck('category_id'))->get()->keyBy('id');
        $prices=CatalogueVariant::where('business_id',$business)->whereIn('product_id',$items->pluck('id'))->where('status','active')->get()->groupBy('product_id');
        $covers=ProductImages::covers($business,$items->pluck('id')->all(),$manage);
        return response()->json(['products'=>$items->map(fn($p)=>['cover_image'=>$covers[$p->id]??null,'id'=>$p->id,'name'=>$p->name,'brand'=>$p->brand,'status'=>$p->status,'garment_type'=>$p->garment_type,'category_name'=>$categories[$p->category_id]->name,'category_id'=>$p->category_id,'category_status'=>$categories[$p->category_id]->status,'version'=>$p->version,'price_min'=>isset($prices[$p->id])?number_format((float)$prices[$p->id]->min('price'),2,'.',''):null,'price_max'=>isset($prices[$p->id])?number_format((float)$prices[$p->id]->max('price'),2,'.',''):null,'active_variants'=>isset($prices[$p->id])?$prices[$p->id]->count():0]),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total(),'can_manage'=>$manage,'currency'=>$workspace->currency]);
    }
    public function show(Request $r,string $business,string $product)
    {
        $manage=Catalogue::manage($r,$business);return response()->json(Catalogue::detail(Catalogue::product($business,$product,$manage),$manage,WorkspaceAccess::business($r,$business)->currency));
    }
    public function store(Request $r,string $business)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$data=$this->productData($r,false);
        // Initial variant uses a dedicated nested request; tenant/role/id fields are never mass assigned.
        $input=$r->validate(['variant'=>['required','array']]);$vr=Request::create('/','POST',$input['variant']+['version'=>1]);$variant=$this->variantData($vr);unset($variant['version']);
        return DB::transaction(function()use($r,$business,$data,$variant){Catalogue::lock($r,$business);Catalogue::category($business,$data['category_id']);Catalogue::uniqueVariant($business,$variant);\App\Support\Entitlements::capacity($business,'products');$p=CatalogueProduct::create($data+['business_id'=>$business]);CatalogueVariant::create($variant+['business_id'=>$business,'product_id'=>$p->id]);Catalogue::requirePublishable($p);return response()->json(Catalogue::detail($p->fresh(),true,WorkspaceAccess::business($r,$business)->currency),201);},3);
    }
    public function update(Request $r,string $business,string $product)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$data=$this->productData($r,true);$version=(int)$data['version'];unset($data['version']);
        return DB::transaction(function()use($r,$business,$product,$data,$version){Catalogue::lock($r,$business);$p=CatalogueProduct::where('business_id',$business)->whereKey($product)->lockForUpdate()->firstOrFail();Catalogue::version($p,$version);Catalogue::category($business,$data['category_id']);$p->fill($data);Catalogue::requirePublishable($p);if($p->isDirty()){$p->version++;$p->save();}return response()->json(Catalogue::detail($p->fresh(),true,WorkspaceAccess::business($r,$business)->currency));},3);
    }
    public function variant(Request $r,string $business,string $product,?string $variant=null)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$data=$this->variantData($r);$version=(int)$data['version'];unset($data['version']);
        return DB::transaction(function()use($r,$business,$product,$variant,$data,$version){Catalogue::lock($r,$business);$p=CatalogueProduct::where('business_id',$business)->whereKey($product)->lockForUpdate()->firstOrFail();Catalogue::version($p,$version);Catalogue::uniqueVariant($business,$data,$variant);
            if($variant){$v=CatalogueVariant::where('business_id',$business)->where('product_id',$product)->whereKey($variant)->lockForUpdate()->firstOrFail();$v->fill($data);$dirty=$v->isDirty();if($dirty)$v->save();}
            else{\App\Support\Entitlements::writable($business);abort_if(CatalogueVariant::where('business_id',$business)->where('product_id',$product)->count()>=50,422,'A product supports at most 50 variants.');CatalogueVariant::create($data+['business_id'=>$business,'product_id'=>$product]);$dirty=true;}
            Catalogue::requirePublishable($p);if($dirty){$p->version++;$p->save();}return response()->json(Catalogue::detail($p->fresh(),true,WorkspaceAccess::business($r,$business)->currency),$variant?200:201);
        },3);
    }
}
