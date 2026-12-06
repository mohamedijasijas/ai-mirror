<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\{Business,BranchInventory,InventoryEvent};
use App\Support\{Inventory,WorkspaceAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class InventoryController extends Controller {
 private function permissions(Request $r,string $business): array {$p=WorkspaceAccess::permissions(WorkspaceAccess::business($r,$business)->pivot->role);return ['changes_plan_enabled'=>\App\Support\Entitlements::allows($business,'inventory_changes'),'can_adjust'=>(in_array('inventory.manage',$p,true)||in_array('inventory.adjust_assigned',$p,true))&&\App\Support\Entitlements::allows($business,'inventory_changes'),'can_history'=>in_array('inventory.manage',$p,true)||in_array('inventory.adjust_assigned',$p,true)];}
 public function index(Request $r,string $business,string $branch) {
  $b=Inventory::branch($r,$business,$branch);$d=$r->validate(['q'=>['nullable','string','max:100'],'stock_status'=>['nullable',Rule::in(['all','in_stock','low_stock','out_of_stock','untracked','unavailable'])]]);$q=Inventory::query($r,$business,$b);
  if(!empty($d['q'])){$term='%'.$d['q'].'%';$q->where(fn($x)=>$x->where('p.name','like',$term)->orWhere('p.brand','like',$term)->orWhere('v.sku','like',$term)->orWhere('v.barcode','like',$term));}
  if(($d['stock_status']??'all')!=='all'){
   if($d['stock_status']==='low_stock')$q->whereRaw('('.Inventory::statusSql($b).") IN ('low_stock','out_of_stock')");
   else $q->whereRaw('('.Inventory::statusSql($b).') = ?',[$d['stock_status']]);
  }
  $page=$q->select(Inventory::columns())->selectRaw(Inventory::statusSql($b).' as stock_status')->orderBy('p.name')->orderBy('v.sku')->orderBy('v.id')->paginate(20);
  return response()->json(['branch'=>['id'=>$b->id,'name'=>$b->name,'code'=>$b->code,'status'=>$b->status],'items'=>$page->getCollection()->map(fn($x)=>Inventory::item($x,$b)),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]+$this->permissions($r,$business));
 }
 public function show(Request $r,string $business,string $branch,string $variant) {$b=Inventory::branch($r,$business,$branch);return response()->json(['item'=>Inventory::item(Inventory::itemQuery($r,$business,$b,$variant),$b)]+$this->permissions($r,$business));}
 public function change(Request $r,string $business,string $branch,string $variant) {
  Inventory::adjust($r,$business,$branch);
  $d=$r->validate(['request_id'=>['required','uuid'],'version'=>['required','integer','min:0'],'operation'=>['required',Rule::in(['set','increase','decrease','threshold'])],'quantity'=>['required_unless:operation,threshold','prohibited_if:operation,threshold','integer','min:0','max:'.Inventory::MAX],'low_stock_threshold'=>['required_if:operation,set,threshold','prohibited_unless:operation,set,threshold','integer','min:0','max:'.Inventory::MAX],'reason'=>['required','string','min:3','max:500']]);
  $d['version']=(int)$d['version'];foreach(['quantity','low_stock_threshold'] as $k)if(isset($d[$k]))$d[$k]=(int)$d[$k];
  $hash=hash('sha256',json_encode([$branch,$variant,$d['version'],$d['operation'],$d['quantity']??null,$d['low_stock_threshold']??null,$d['reason']],JSON_THROW_ON_ERROR));
  return DB::transaction(function()use($r,$business,$branch,$variant,$d,$hash){
   Business::whereKey($business)->lockForUpdate()->firstOrFail();$b=Inventory::adjust($r,$business,$branch);$item=Inventory::itemQuery($r,$business,$b,$variant);
   $old=InventoryEvent::where('business_id',$business)->where('actor_id',$r->user()->id)->where('request_id',$d['request_id'])->first();
   if($old){abort_unless(hash_equals($old->request_hash,$hash),409,'This stock request was already used with different values.');return response()->json(['event'=>$old,'replayed'=>true]);}
   $stock=BranchInventory::where('business_id',$business)->where('branch_id',$branch)->where('variant_id',$variant)->lockForUpdate()->first();
   abort_if(($stock?->version??0)!==$d['version'],409,'Stock changed. Reload the item before saving.');
   abort_if(!$stock&&$d['operation']!=='set',422,'Set the initial stock count before making adjustments.');
   if(in_array($d['operation'],['increase','decrease'],true))abort_if($d['quantity']<1,422,'Stock adjustments must be at least one unit.');
   $before=$stock?->quantity;$threshold=$stock?->low_stock_threshold;
   $after=match($d['operation']){'set'=>$d['quantity'],'increase'=>$before+$d['quantity'],'decrease'=>$before-$d['quantity'],'threshold'=>$before};$nextThreshold=$d['low_stock_threshold']??$threshold;
   abort_if($after<0,422,'Stock cannot become negative.');abort_if($after>Inventory::MAX,422,'Stock cannot exceed 1000000 units.');
   $dirty=!$stock||$before!==$after||$threshold!==$nextThreshold;
   if(!$stock)$stock=new BranchInventory(['business_id'=>$business,'branch_id'=>$branch,'product_id'=>$item->product_id,'variant_id'=>$variant,'version'=>1]);elseif($dirty)$stock->version++;
   if($dirty)$stock->fill(['quantity'=>$after,'low_stock_threshold'=>$nextThreshold])->save();
   $event=InventoryEvent::create(['business_id'=>$business,'branch_id'=>$branch,'product_id'=>$item->product_id,'variant_id'=>$variant,'actor_id'=>$r->user()->id,'request_id'=>$d['request_id'],'request_hash'=>$hash,'operation'=>$d['operation'],'reason'=>$d['reason'],'sku'=>$item->sku,'product_name'=>$item->product_name,'before_quantity'=>$before,'after_quantity'=>$after,'before_threshold'=>$threshold,'after_threshold'=>$nextThreshold,'delta'=>$after-($before??0),'stock_version'=>$stock->version,'created_at'=>now()]);
   return response()->json(['event'=>$event,'replayed'=>false],201);
  },3);
 }
 public function events(Request $r,string $business,string $branch) {
  $b=Inventory::branch($r,$business,$branch);abort_unless($this->permissions($r,$business)['can_history'],403,'Your workspace role does not allow this action.');$d=$r->validate(['variant_id'=>['nullable','uuid']]);
  $q=InventoryEvent::where('inventory_events.business_id',$business)->where('branch_id',$branch)->leftJoin('users','users.id','=','inventory_events.actor_id');
  if(!empty($d['variant_id'])){Inventory::itemQuery($r,$business,$b,$d['variant_id']);$q->where('variant_id',$d['variant_id']);}
  // Assigned managers must not recover hidden catalogue details through historical rows.
  if(!Inventory::manager($r,$business))$q->whereIn('variant_id',Inventory::query($r,$business,$b)->select('v.id'));
  $page=$q->orderByDesc('inventory_events.created_at')->orderByDesc('inventory_events.id')->paginate(20,['inventory_events.*','users.name as actor_name']);
  return response()->json(['events'=>$page->items(),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]);
 }
}
