<?php
namespace App\Support;
use App\Models\{Business,CatalogueCategory,CatalogueProduct,CatalogueVariant};
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
/** Canonical, tenant-scoped plans. All callers hold the business write lock. */
final class CatalogueTransfer
{
    public static function snapshot(string $business): array
    {
        return ['currency'=>Business::findOrFail($business)->currency,
            'categories'=>CatalogueCategory::where('business_id',$business)->orderBy('id')->get()->toArray(),
            'products'=>CatalogueProduct::where('business_id',$business)->orderBy('id')->get()->toArray(),
            'variants'=>CatalogueVariant::where('business_id',$business)->orderBy('id')->get()->toArray()];
    }
    public static function fingerprint(array $s): string {return hash('sha256',json_encode($s,JSON_THROW_ON_ERROR));}
    private static function different(array $data,array $old): bool {foreach($data as $k=>$v)if((string)$v!==(string)($old[$k]??''))return true;return false;}
    public static function plan(array $rows,string $kind,array $s): array
    {
        $errors=[];$samples=[];$plan=['categories'=>[],'products'=>[]];$summary=array_fill_keys(['new_categories','updated_categories','unchanged_categories','new_products','updated_products','unchanged_products','new_variants','updated_variants','unchanged_variants'],0);
        $cats=array_column($s['categories'],null,'id');$products=array_column($s['products'],null,'id');$variants=array_column($s['variants'],null,'id');$codes=array_column($s['categories'],'id','code');
        $error=function($row,$field,$message)use(&$errors){$errors[]=['row'=>$row,'field'=>$field,'message'=>__($message)];};
        $validate=function($row,$d,$rules)use($error){$v=Validator::make($d,$rules);if($v->fails()){foreach($v->errors()->messages() as $k=>$messages)foreach($messages as $message)$error($row,$k,$message);return false;}return true;};
        $seen=[];$seenCodes=[];$groups=[];$seenVariants=[];$seenSku=[];$seenBarcode=[];
        $skuOwners=array_column($s['variants'],'id','sku');$barcodeOwners=[];foreach($s['variants'] as $v)if($v['barcode']!==null)$barcodeOwners[$v['barcode']]=$v['id'];
        foreach($rows as $entry){$row=$entry['row'];$d=$entry['data'];
            foreach($d as $k=>$v)$d[$k]=trim($v);
            foreach(['code','category_code','product_key','sku','barcode'] as $k)if(isset($d[$k]))$d[$k]=Str::upper($d[$k]);
            if($kind==='categories'){
                if(!$validate($row,$d,['category_id'=>['nullable','uuid'],'category_version'=>['nullable','integer','min:1'],'name'=>['required','string','max:120'],'code'=>['required','max:32','regex:/^[A-Z0-9][A-Z0-9_-]*$/'],'description'=>['nullable','max:500'],'status'=>['required',Rule::in(['active','inactive'])]]))continue;
                $id=$d['category_id'];$old=$cats[$id]??null;
                if($id!==''&&(!$old||(int)$d['category_version']!==$old['version']))$error($row,'category_id','Category is unavailable or its version changed.');
                if($id===''&&$d['category_version']!=='')$error($row,'category_version','New records must have a blank ID and version.');
                if($id!==''&&isset($seen[$id]))$error($row,'category_id','This record appears more than once in the CSV.');$seen[$id]=true;
                if(isset($seenCodes[$d['code']])||(isset($codes[$d['code']])&&$codes[$d['code']]!==$id))$error($row,'code','Category code already exists in this business.');$seenCodes[$d['code']]=true;
                $data=['name'=>$d['name'],'code'=>$d['code'],'description'=>$d['description']===''?null:$d['description'],'status'=>$d['status']];$action=$id===''?'new':(self::different($data,$old??[])?'updated':'unchanged');
                $plan['categories'][]=['id'=>$id?:Str::uuid()->toString(),'action'=>$action,'data'=>$data];$summary[$action.'_categories']++;$samples[]=['row'=>$row,'name'=>$d['name'],'identifier'=>$d['code'],'action'=>$action];continue;
            }
            if(!$validate($row,$d,['product_id'=>['nullable','uuid'],'product_version'=>['nullable','integer','min:1'],'product_key'=>['nullable','max:32','regex:/^[A-Z0-9][A-Z0-9_-]*$/'],'product_name'=>['required','max:160'],'category_code'=>['required','max:32'],'brand'=>['nullable','max:100'],'description'=>['nullable','max:2000'],'garment_type'=>['required',Rule::in(['top','bottom','dress','saree','outerwear','accessory','other'])],'audience'=>['required',Rule::in(['women','men','unisex','kids'])],'product_status'=>['required',Rule::in(['draft','active','archived'])],'currency'=>['required',Rule::in([$s['currency']])]]))continue;
            $id=$d['product_id'];$old=$products[$id]??null;$key=$id!==''?'id:'.$id:'new:'.$d['product_key'];
            if($id!==''&&(!$old||(int)$d['product_version']!==$old['version']))$error($row,'product_id','Product is unavailable or its version changed.');
            if($id===''&&($d['product_key']===''||$d['product_version']!==''))$error($row,'product_key','New products need a product key and blank ID and version.');
            if($id!==''&&$d['product_key']!=='')$error($row,'product_key','Existing products must have a blank product key.');
            $category=$codes[$d['category_code']]??null;if(!$category)$error($row,'category_code','Category code is unavailable. Import categories first.');
            $data=['name'=>$d['product_name'],'category_id'=>$category,'brand'=>$d['brand']===''?null:$d['brand'],'description'=>$d['description']===''?null:$d['description'],'garment_type'=>$d['garment_type'],'audience'=>$d['audience'],'status'=>$d['product_status']];
            if(isset($groups[$key])){if($groups[$key]['data']!==$data||$groups[$key]['version']!==$d['product_version'])$error($row,'product_name','Rows for one product must have identical product details and version.');}
            else $groups[$key]=['id'=>$id?:Str::uuid()->toString(),'new'=>$id==='','data'=>$data,'version'=>$d['product_version'],'row'=>$row,'variants'=>[],'old'=>$old];
            $variantFields=['variant_id','sku','barcode','size','colour','price','variant_status'];$hasVariant=false;foreach($variantFields as $f)if($d[$f]!=='')$hasVariant=true;
            if(!$hasVariant){if($id==='')$error($row,'sku','A new product needs at least one variant.');$samples[]=['row'=>$row,'name'=>$d['product_name'],'identifier'=>'','action'=>'metadata'];continue;}
            if(!$validate($row,$d,['variant_id'=>['nullable','uuid'],'sku'=>['required','max:64','regex:/^[A-Z0-9][A-Z0-9._-]*$/'],'barcode'=>['nullable','max:64','regex:/^[A-Z0-9][A-Z0-9._-]*$/'],'size'=>['nullable','max:40'],'colour'=>['nullable','max:60'],'price'=>['required','regex:/^\d{1,9}(\.\d{1,2})?$/'],'variant_status'=>['required',Rule::in(['active','inactive'])]]))continue;
            $vid=$d['variant_id'];$vold=$variants[$vid]??null;
            if($vid!==''&&(!$vold||$vold['product_id']!==$id))$error($row,'variant_id','Variant is unavailable for this product.');
            if($vid!==''&&isset($seenVariants[$vid]))$error($row,'variant_id','This record appears more than once in the CSV.');$seenVariants[$vid]=true;
            foreach(['sku','barcode'] as $f){if($d[$f]==='')continue;$owners=$f==='sku'?$skuOwners:$barcodeOwners;$fileSeen=$f==='sku'?$seenSku:$seenBarcode;
                if(isset($fileSeen[$d[$f]])||(isset($owners[$d[$f]])&&$owners[$d[$f]]!==$vid))$error($row,$f,$f==='sku'?'SKU already exists in this business.':'Barcode already exists in this business.');
                if($f==='sku')$seenSku[$d[$f]]=true;else $seenBarcode[$d[$f]]=true;
            }
            $vd=['sku'=>$d['sku'],'barcode'=>$d['barcode']?:null,'size'=>$d['size']?:null,'colour'=>$d['colour']?:null,'price'=>number_format((float)$d['price'],2,'.',''),'status'=>$d['variant_status']];
            // String "0" is a valid identifier, size or colour; do not turn it into null.
            foreach(['barcode','size','colour'] as $f)$vd[$f]=$d[$f]===''?null:$d[$f];
            $action=$vid===''?'new':(self::different($vd,$vold??[])?'updated':'unchanged');$groups[$key]['variants'][]=['id'=>$vid?:Str::uuid()->toString(),'action'=>$action,'data'=>$vd];$summary[$action.'_variants']++;
            $samples[]=['row'=>$row,'name'=>$d['product_name'],'identifier'=>$d['sku'],'action'=>$action];
        }
        foreach($groups as $g){$final=[];foreach($s['variants'] as $v)if($v['product_id']===$g['id'])$final[$v['id']]=$v;foreach($g['variants'] as $v)$final[$v['id']]=$v['data'];
            if(count($final)>50)$error($g['row'],'sku','A product supports at most 50 variants.');
            if($g['data']['status']==='active'){
                if(($cats[$g['data']['category_id']]['status']??null)!=='active')$error($g['row'],'category_code','Active products require an active category.');
                if(!array_filter($final,fn($v)=>$v['status']==='active'))$error($g['row'],'variant_status','An active product needs at least one active variant.');
            }
            $changed=self::different($g['data'],$g['old']??[])||array_filter($g['variants'],fn($v)=>$v['action']!=='unchanged');$action=$g['new']?'new':($changed?'updated':'unchanged');$summary[$action.'_products']++;$plan['products'][]=['id'=>$g['id'],'action'=>$action,'data'=>$g['data'],'variants'=>$g['variants']];
        }
        return ['valid'=>!$errors,'row_errors'=>array_slice($errors,0,200),'total_errors'=>count($errors),'errors_truncated'=>count($errors)>200,'summary'=>$summary,'samples'=>array_slice($samples,0,30),'row_count'=>count($rows),'plan'=>$plan];
    }
    public static function apply(string $business,array $plan): void
    {
        foreach($plan['categories'] as $c){if($c['action']==='unchanged')continue;if($c['action']==='new'){$m=new CatalogueCategory;$m->id=$c['id'];$m->business_id=$business;}else{$m=Catalogue::category($business,$c['id']);$m->version++;}$m->fill($c['data'])->save();}
        foreach($plan['products'] as $p){if($p['action']==='unchanged')continue;
            if($p['action']==='new'){$m=new CatalogueProduct;$m->id=$p['id'];$m->business_id=$business;}else{$m=Catalogue::product($business,$p['id'],true);$m->version++;}$m->fill($p['data'])->save();
            foreach($p['variants'] as $v){if($v['action']==='unchanged')continue;if($v['action']==='new'){$vm=new CatalogueVariant;$vm->id=$v['id'];$vm->business_id=$business;$vm->product_id=$m->id;}else $vm=CatalogueVariant::where('business_id',$business)->where('product_id',$m->id)->whereKey($v['id'])->firstOrFail();$vm->fill($v['data'])->save();}
            Catalogue::requirePublishable($m);
        }
    }
    public static function exportRows(string $kind,array $s,array $f=[]): array
    {
        $rows=[];$categories=array_column($s['categories'],null,'id');$variants=[];foreach($s['variants'] as $v)$variants[$v['product_id']][]=$v;
        $source=$kind==='categories'?$s['categories']:$s['products'];
        foreach($source as $item){if(($f['status']??'all')!=='all'&&$item['status']!==$f['status'])continue;if(!empty($f['category_id'])&&($item['category_id']??null)!==$f['category_id'])continue;
            if(!empty($f['q'])){$hay=$item['name'].' '.($item['brand']??$item['code']??'');foreach($variants[$item['id']]??[] as $v)$hay.=' '.$v['sku'].' '.$v['barcode'];if(!str_contains(mb_strtolower($hay),mb_strtolower($f['q'])))continue;}
            if($kind==='categories')$rows[]=['category_id'=>$item['id'],'category_version'=>$item['version']]+$item;
            else foreach($variants[$item['id']]??[null] as $v)$rows[]=['product_id'=>$item['id'],'product_version'=>$item['version'],'product_key'=>'','product_name'=>$item['name'],'category_code'=>$categories[$item['category_id']]['code'],'brand'=>$item['brand'],'description'=>$item['description'],'garment_type'=>$item['garment_type'],'audience'=>$item['audience'],'product_status'=>$item['status'],'variant_id'=>$v['id']??'','sku'=>$v['sku']??'','barcode'=>$v['barcode']??'','size'=>$v['size']??'','colour'=>$v['colour']??'','price'=>$v['price']??'','variant_status'=>$v['status']??'','currency'=>$s['currency']];
            abort_if(count($rows)>5000,422,'Export is limited to 5000 rows. Use narrower filters.');
        }return $rows;
    }
}
