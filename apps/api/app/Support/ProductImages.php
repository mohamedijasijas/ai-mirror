<?php
namespace App\Support;
use App\Models\CatalogueImage;
use App\Models\CatalogueProduct;
use App\Models\CatalogueVariant;
use Illuminate\Support\Facades\Storage;
final class ProductImages
{
    public static function eligible($query,string $business): void
    {
        $query->where(fn($q)=>$q->whereNull('variant_id')->orWhereIn('variant_id',CatalogueVariant::where('business_id',$business)->where('status','active')->select('id')));
    }
    public static function payload(CatalogueImage $image,bool $manage): array
    {
        $data=['id'=>$image->id,'product_id'=>$image->product_id,'variant_id'=>$image->variant_id,'purpose'=>$image->purpose,'view_angle'=>$image->view_angle,'alt_text'=>$image->alt_text,'width'=>$image->width,'height'=>$image->height,'bytes'=>$image->bytes,'position'=>$image->position,'is_cover'=>$image->cover_slot===1,'url'=>'/api/v1/businesses/'.$image->business_id.'/catalogue/products/'.$image->product_id.'/images/'.$image->id.'/file'];
        $data['thumbnail_url']=$data['url'].'?thumbnail=1';
        if($manage){$data['review_status']=$image->review_status;$data['review_note']=$image->review_note;$data['reviewed_by']=$image->reviewed_by;$data['reviewed_at']=$image->reviewed_at;}
        return $data;
    }
    public static function detail(CatalogueProduct $p,bool $manage): array
    {
        $query=CatalogueImage::where('business_id',$p->business_id)->where('product_id',$p->id);
        if(!$manage){$query->where('purpose','gallery');self::eligible($query,$p->business_id);}
        $data=['images'=>$query->orderBy('purpose')->orderBy('position')->orderBy('id')->get()->map(fn($i)=>self::payload($i,$manage))];
        if($manage){$q=CatalogueImage::where('business_id',$p->business_id)->where('product_id',$p->id)->where('purpose','ai_reference')->where('review_status','approved');self::eligible($q,$p->business_id);$data['reviewed_reference_count']=$q->count();}
        return $data;
    }
    public static function covers(string $business,array $ids,bool $manage): array
    {
        $q=CatalogueImage::where('business_id',$business)->whereIn('product_id',$ids)->where('purpose','gallery');if(!$manage)self::eligible($q,$business);
        return $q->orderByDesc('cover_slot')->orderBy('position')->orderBy('id')->get()->groupBy('product_id')->map(fn($rows)=>self::payload($rows->first(),false))->all();
    }
    public static function removeBytes(CatalogueImage $image): bool
    {
        if(!$image->path&&!$image->thumbnail_path)return true;
        try {
            $disk=Storage::disk('local');foreach([$image->path,$image->thumbnail_path] as $path)if($path&&$disk->exists($path)&&!$disk->delete($path))return false;
            CatalogueImage::onlyTrashed()->whereKey($image->id)->update(['path'=>null,'thumbnail_path'=>null]);return true;
        }catch(\Throwable $error){report($error);return false;}
    }
}
