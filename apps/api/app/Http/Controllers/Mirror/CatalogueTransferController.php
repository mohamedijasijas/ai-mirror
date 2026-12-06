<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\CatalogueImport;
use App\Support\{Catalogue,CatalogueCsv,CatalogueTransfer,WorkspaceAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class CatalogueTransferController extends Controller
{
    private function access(Request $r,string $business){return WorkspaceAccess::business($r,$business,'catalogue.manage');}
    private function present(CatalogueImport $p,bool $samples=false): array
    {
        return ['id'=>$p->id,'kind'=>$p->kind,'status'=>$p->state(),'row_count'=>$p->row_count,'summary'=>$p->summary,'expires_at'=>$p->expires_at->toIso8601String(),'applied_at'=>$p->applied_at?->toIso8601String(),'created_at'=>$p->created_at->toIso8601String()]+($samples?['samples'=>$p->plan['samples']??[]]:[]);
    }
    public function preview(Request $r,string $business)
    {
        $this->access($r,$business);\App\Support\Entitlements::feature($business,'bulk_import');$d=$r->validate(['kind'=>['required',Rule::in(['categories','products'])],'file'=>['required','file','max:1024']]);
        $bytes=file_get_contents($r->file('file')->getRealPath());$rows=CatalogueCsv::parse($bytes,$d['kind']);
        return DB::transaction(function()use($r,$business,$d,$rows,$bytes){Catalogue::lock($r,$business);\App\Support\Entitlements::feature($business,'bulk_import');$s=CatalogueTransfer::snapshot($business);$result=CatalogueTransfer::plan($rows,$d['kind'],$s);$plan=$result['plan'];unset($result['plan']);if(!$result['valid'])return response()->json($result);
            // Limit retained preview payloads; prior previews remain readable but expire explicitly.
            CatalogueImport::where('business_id',$business)->where('user_id',$r->user()->id)->where('status','preview')->where('expires_at','<=',now())->update(['plan'=>null,'status'=>'expired']);
            $pending=CatalogueImport::where('business_id',$business)->where('user_id',$r->user()->id)->where('status','preview')->orderByDesc('created_at')->orderByDesc('id')->get();foreach($pending->skip(4) as $old)$old->update(['plan'=>null,'status'=>'expired']);
            if($result['summary']['new_products']>0)\App\Support\Entitlements::capacity($business,'products',$result['summary']['new_products']);
            $p=CatalogueImport::create(['business_id'=>$business,'user_id'=>$r->user()->id,'kind'=>$d['kind'],'status'=>'preview','fingerprint'=>CatalogueTransfer::fingerprint($s),'file_hash'=>hash('sha256',$bytes),'plan'=>['changes'=>$plan,'samples'=>$result['samples']],'summary'=>$result['summary'],'row_count'=>count($rows),'expires_at'=>now()->addMinutes(15)]);
            return response()->json($result+['import'=>$this->present($p,true)],201);
        },3);
    }
    public function index(Request $r,string $business){$this->access($r,$business);return response()->json(['imports'=>CatalogueImport::where('business_id',$business)->where('user_id',$r->user()->id)->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get()->map(fn($p)=>$this->present($p))]);}
    private function owned(Request $r,string $business,string $import){return CatalogueImport::where('business_id',$business)->where('user_id',$r->user()->id)->whereKey($import)->lockForUpdate()->firstOrFail();}
    public function show(Request $r,string $business,string $import){$this->access($r,$business);$p=$this->owned($r,$business,$import);return response()->json(['import'=>$this->present($p,$p->state()==='preview')]);}
    public function apply(Request $r,string $business,string $import)
    {
        $this->access($r,$business);$r->validate(['confirm'=>['required','accepted']]);
        return DB::transaction(function()use($r,$business,$import){Catalogue::lock($r,$business);$p=$this->owned($r,$business,$import);if($p->status==='applied')return response()->json(['import'=>$this->present($p),'replayed'=>true]);
            abort_unless($p->state()==='preview'&&$p->plan,409,'Import preview expired. Preview the CSV again.');
            abort_unless(hash_equals($p->fingerprint,CatalogueTransfer::fingerprint(CatalogueTransfer::snapshot($business))),409,'Catalogue changed after preview. Preview the CSV again.');
            \App\Support\Entitlements::feature($business,'bulk_import');if(($p->summary['new_products']??0)>0)\App\Support\Entitlements::capacity($business,'products',$p->summary['new_products']);
            CatalogueTransfer::apply($business,$p->plan['changes']);$p->update(['status'=>'applied','applied_at'=>now(),'plan'=>null]);return response()->json(['import'=>$this->present($p),'replayed'=>false]);
        },3);
    }
    public function download(Request $r,string $business,string $format)
    {
        $workspace=$this->access($r,$business);abort_unless(in_array($format,['template','export'],true),404);$kind=$r->validate(['kind'=>['required',Rule::in(['categories','products'])]])['kind'];
        $f=$r->validate(['q'=>['nullable','string','max:100'],'status'=>['nullable',Rule::in($kind==='categories'?['all','active','inactive']:['all','draft','active','archived'])],'category_id'=>['nullable','uuid']]);
        $rows=DB::transaction(function()use($r,$business,$format,$kind,$f,$workspace){Catalogue::lock($r,$business);\App\Support\Entitlements::feature($business,$format==='export'?'bulk_export':'bulk_import');if(!empty($f['category_id']))Catalogue::category($business,$f['category_id']);
            if($format==='export')return CatalogueTransfer::exportRows($kind,CatalogueTransfer::snapshot($business),$f);
            if($kind==='categories')return [['name'=>'Demo tops','code'=>'DEMO-TOPS','description'=>'Replace this example before importing.','status'=>'active']];
            $base=['product_key'=>'DEMO-SHIRT','product_name'=>'Demo cotton shirt','category_code'=>'DEMO-TOPS','garment_type'=>'top','audience'=>'unisex','product_status'=>'draft','variant_status'=>'active','price'=>'2490.00','colour'=>'Black','currency'=>$workspace->currency];return [$base+['sku'=>'DEMO-SHIRT-M','barcode'=>'001000001','size'=>'M'],$base+['sku'=>'DEMO-SHIRT-L','barcode'=>'001000002','size'=>'L']];
        },3);
        return response(CatalogueCsv::encode($kind,$rows),200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="mirror-'.$kind.'-'.$format.'.csv"','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
