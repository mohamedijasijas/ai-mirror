<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\CatalogueImage;
use App\Models\CatalogueProduct;
use App\Models\CatalogueVariant;
use App\Support\Catalogue;
use App\Support\GarmentImage;
use App\Support\ProductImages;
use App\Support\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class ProductImageController extends Controller
{
    private function locked(Request $r,string $business,string $product,int $version): CatalogueProduct
    {
        Catalogue::lock($r,$business);$p=CatalogueProduct::where('business_id',$business)->whereKey($product)->lockForUpdate()->firstOrFail();Catalogue::version($p,$version);return $p;
    }
    private function variant(string $business,string $product,?string $variant): void
    {
        if($variant)abort_unless(CatalogueVariant::where('business_id',$business)->where('product_id',$product)->whereKey($variant)->where('status','active')->exists(),422,'Choose an active variant from this product.');
    }
    private function image(string $business,string $product,string $image): CatalogueImage { return CatalogueImage::where('business_id',$business)->where('product_id',$product)->whereKey($image)->firstOrFail(); }
    private function result(Request $r,CatalogueProduct $p,int $status=200)
    {
        return response()->json(Catalogue::detail($p->fresh(),true,WorkspaceAccess::business($r,$p->business_id)->currency),$status);
    }
    public function upload(Request $r,string $business,string $product)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');Catalogue::product($business,$product,true);
        $data=$r->validate(['version'=>['required','integer','min:1'],'purpose'=>['required',Rule::in(['gallery','ai_reference'])],'variant_id'=>['nullable','uuid'],'view_angle'=>['required',Rule::in(['front','back','side','detail','other'])],'alt_text'=>['nullable','string','max:200'],'review_status'=>['prohibited'],'review_note'=>['prohibited'],'image'=>['required','file','image','mimes:jpg,jpeg,png,webp','extensions:jpg,jpeg,png,webp','max:5120','dimensions:min_width=256,min_height=256,max_width=4096,max_height=4096']]);
        \App\Support\Entitlements::writable($business);if($data['purpose']==='ai_reference')\App\Support\Entitlements::feature($business,'ai_reference_uploads');
        $normalized=GarmentImage::normalize($r->file('image'));$path=null;$thumbnailPath=null;
        try {
            return DB::transaction(function()use($r,$business,$product,$data,$normalized,&$path,&$thumbnailPath){
                $p=$this->locked($r,$business,$product,(int)$data['version']);\App\Support\Entitlements::writable($business);if($data['purpose']==='ai_reference')\App\Support\Entitlements::feature($business,'ai_reference_uploads');$this->variant($business,$product,$data['variant_id']??null);
                $q=CatalogueImage::where('business_id',$business)->where('product_id',$product)->where('purpose',$data['purpose']);$limit=$data['purpose']==='gallery'?12:6;
                abort_if($q->count()>=$limit,422,'This product has reached its image limit.');
                $position=(int)(clone $q)->max('position')+1;$cover=$data['purpose']==='gallery'&&!CatalogueImage::where('business_id',$business)->where('product_id',$product)->where('cover_slot',1)->exists();
                $path='catalogue-images/'.$business.'/'.$product.'/'.Str::uuid().'.'.$normalized['extension'];
                abort_unless(Storage::disk('local')->put($path,$normalized['contents']),500,'The image could not be stored. Try again.');
                $thumbnailPath=substr($path,0,strrpos($path,'.')).'.thumb.'.$normalized['extension'];
                abort_unless(Storage::disk('local')->put($thumbnailPath,$normalized['thumbnail']),500,'The image could not be stored. Try again.');
                CatalogueImage::create(['business_id'=>$business,'product_id'=>$product,'variant_id'=>$data['variant_id']??null,'purpose'=>$data['purpose'],'view_angle'=>$data['view_angle'],'alt_text'=>$data['alt_text']??null,'review_status'=>$data['purpose']==='ai_reference'?'pending':null,'review_note'=>null,'position'=>$position,'cover_slot'=>$cover?1:null,'path'=>$path,'thumbnail_path'=>$thumbnailPath,'mime'=>$normalized['mime'],'width'=>$normalized['width'],'height'=>$normalized['height'],'bytes'=>$normalized['bytes']]);
                $p->version++;$p->save();return $this->result($r,$p,201);
            });
        } catch(\Throwable $error){foreach([$path,$thumbnailPath] as $written)if($written){try{Storage::disk('local')->delete($written);}catch(\Throwable $cleanup){report($cleanup);}}throw $error;}
    }
    public function update(Request $r,string $business,string $product,string $image)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$initial=$this->image($business,$product,$image);$reference=$initial->purpose==='ai_reference';
        $data=$r->validate(['version'=>['required','integer','min:1'],'variant_id'=>['present','nullable','uuid'],'alt_text'=>['present','nullable','string','max:200'],'view_angle'=>['required',Rule::in(['front','back','side','detail','other'])],'make_cover'=>['required','boolean'],'review_status'=>$reference?['required',Rule::in(['pending','approved','rejected'])]:['prohibited'],'review_note'=>$reference?['nullable','string','max:500']:['prohibited']]);
        return DB::transaction(function()use($r,$business,$product,$image,$data,$reference){
            $p=$this->locked($r,$business,$product,(int)$data['version']);$row=$this->image($business,$product,$image);$this->variant($business,$product,$data['variant_id']);
            abort_if($reference&&$data['make_cover'],422,'AI references cannot be catalogue covers.');
            $status=$reference?$data['review_status']:null;
            if($reference&&$row->review_status==='approved'&&($row->variant_id!==$data['variant_id']||$row->view_angle!==$data['view_angle']))$status='pending';
            abort_if($status==='approved'&&($row->width<512||$row->height<512),422,'Reviewed AI references need at least 512 pixels on each side.');
            if($reference){if($status==='pending'){$row->reviewed_by=null;$row->reviewed_at=null;}elseif($status!==$row->review_status||($data['review_note']??null)!==$row->review_note){$row->reviewed_by=$r->user()->id;$row->reviewed_at=now();}}
            $row->fill(['variant_id'=>$data['variant_id'],'alt_text'=>$data['alt_text'],'view_angle'=>$data['view_angle'],'review_status'=>$status,'review_note'=>$reference?($data['review_note']??null):null]);
            if($data['make_cover']&&$row->cover_slot!==1){CatalogueImage::where('business_id',$business)->where('product_id',$product)->where('cover_slot',1)->update(['cover_slot'=>null]);$row->cover_slot=1;}
            elseif(!$data['make_cover'])$row->cover_slot=null;
            if($row->isDirty()){$row->save();$p->version++;$p->save();}
            return $this->result($r,$p);
        },3);
    }
    public function order(Request $r,string $business,string $product)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$data=$r->validate(['version'=>['required','integer','min:1'],'purpose'=>['required',Rule::in(['gallery','ai_reference'])],'image_ids'=>['present','array','max:12'],'image_ids.*'=>['required','uuid','distinct']]);
        return DB::transaction(function()use($r,$business,$product,$data){
            $p=$this->locked($r,$business,$product,(int)$data['version']);$rows=CatalogueImage::where('business_id',$business)->where('product_id',$product)->where('purpose',$data['purpose'])->orderBy('position')->orderBy('id')->get()->keyBy('id');$expected=$rows->keys()->sort()->values()->all();$received=collect($data['image_ids'])->sort()->values()->all();
            abort_unless($expected===$received,422,'The image order must include every current image of this purpose.');$changed=false;
            foreach($data['image_ids'] as $i=>$id){$row=$rows[$id];if($row->position!==$i+1){$row->position=$i+1;$row->save();$changed=true;}}
            if($changed){$p->version++;$p->save();}return $this->result($r,$p);
        },3);
    }
    public function destroy(Request $r,string $business,string $product,string $image)
    {
        WorkspaceAccess::business($r,$business,'catalogue.manage');$version=(int)$r->validate(['version'=>['required','integer','min:1']])['version'];$removed=null;
        $response=DB::transaction(function()use($r,$business,$product,$image,$version,&$removed){
            $p=$this->locked($r,$business,$product,$version);$row=$this->image($business,$product,$image);$wasCover=$row->cover_slot===1;$row->cover_slot=null;$row->save();$row->delete();$removed=$row;
            if($wasCover){$q=CatalogueImage::where('business_id',$business)->where('product_id',$product)->where('purpose','gallery');ProductImages::eligible($q,$business);$next=$q->orderBy('position')->orderBy('id')->first();if($next)$next->update(['cover_slot'=>1]);}
            $p->version++;$p->save();return $this->result($r,$p);
        },3);
        if($removed&&!ProductImages::removeBytes($removed))report(new \RuntimeException('Product image deletion needs a purge retry.'));
        return $response;
    }
    public function file(Request $r,string $business,string $product,string $image)
    {
        $manage=Catalogue::manage($r,$business);Catalogue::product($business,$product,$manage);$q=CatalogueImage::where('business_id',$business)->where('product_id',$product)->whereKey($image);
        if(!$manage){$q->where('purpose','gallery');ProductImages::eligible($q,$business);}$row=$q->firstOrFail();$path=$r->boolean('thumbnail')?($row->thumbnail_path??$row->path):$row->path;abort_unless($path&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->response($path,'garment-image'.($row->mime==='image/jpeg'?'.jpg':'.png'),['Content-Type'=>$row->mime,'X-Content-Type-Options'=>'nosniff','Content-Disposition'=>'inline','Cache-Control'=>'private, no-store']);
    }
}
