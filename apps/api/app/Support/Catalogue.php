<?php
namespace App\Support;
use App\Models\CatalogueCategory;
use App\Models\CatalogueProduct;
use App\Models\CatalogueVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class Catalogue
{
    public static function manage(Request $r,string $business): bool { return in_array('catalogue.manage',WorkspaceAccess::permissions(WorkspaceAccess::business($r,$business,'catalogue.view')->pivot->role),true); }
    public static function lock(Request $r,string $business): void { DB::table('businesses')->where('id',$business)->lockForUpdate()->firstOrFail();WorkspaceAccess::business($r,$business,'catalogue.manage'); }
    public static function version($item,int $version): void { abort_if($item->version!==$version,409,'Catalogue changed. Reload before saving.'); }
    public static function category(string $business,string $id): CatalogueCategory { return CatalogueCategory::where('business_id',$business)->whereKey($id)->firstOrFail(); }
    public static function product(string $business,string $id,bool $manage): CatalogueProduct
    {
        $q=CatalogueProduct::where('business_id',$business)->whereKey($id);
        if(!$manage)$q->where('status','active')->whereIn('category_id',CatalogueCategory::where('business_id',$business)->where('status','active')->select('id'));
        return $q->firstOrFail();
    }
    public static function requirePublishable(CatalogueProduct $product): void
    {
        if($product->status!=='active')return;
        abort_unless(self::category($product->business_id,$product->category_id)->status==='active',422,'Active products require an active category.');
        abort_unless(CatalogueVariant::where('business_id',$product->business_id)->where('product_id',$product->id)->where('status','active')->exists(),422,'An active product needs at least one active variant.');
    }
    public static function detail(CatalogueProduct $product,bool $manage,string $currency): array
    {
        $variants=CatalogueVariant::where('business_id',$product->business_id)->where('product_id',$product->id);
        if(!$manage)$variants->where('status','active');
        return ProductImages::detail($product,$manage)+['product'=>$product,'category'=>self::category($product->business_id,$product->category_id),'variants'=>$variants->orderBy('created_at')->orderBy('id')->get(),'can_manage'=>$manage,'currency'=>$currency];
    }
    public static function uniqueVariant(string $business,array $data,?string $ignore=null): void
    {
        foreach(['sku','barcode'] as $field)if(!empty($data[$field])){
            $q=CatalogueVariant::where('business_id',$business)->where($field,$data[$field]);if($ignore)$q->where('id','!=',$ignore);
            abort_if($q->exists(),409,$field==='sku'?'SKU already exists in this business.':'Barcode already exists in this business.');
        }
    }
}
