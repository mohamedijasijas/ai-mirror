<?php
namespace App\Support;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class Inventory {
 public const MAX=1000000;
 public static function manager(Request $r,string $business): bool {return in_array('inventory.manage',WorkspaceAccess::permissions(WorkspaceAccess::business($r,$business,'inventory.view')->pivot->role),true);}
 public static function branch(Request $r,string $business,string $branch): Branch {WorkspaceAccess::business($r,$business,'inventory.view');return BranchAccess::branch($r,$business,$branch);}
 public static function adjust(Request $r,string $business,string $branch): Branch {
  $b=self::branch($r,$business,$branch);$p=WorkspaceAccess::permissions(WorkspaceAccess::business($r,$business)->pivot->role);
  abort_unless(in_array('inventory.manage',$p,true)||in_array('inventory.adjust_assigned',$p,true),403,'Your workspace role does not allow this action.');
  Entitlements::feature($business,'inventory_changes');
  abort_unless($b->status==='active',422,'Activate this branch before adjusting stock.');return $b;
 }
 public static function query(Request $r,string $business,Branch $b) {
  $q=DB::table('catalogue_variants as v')->join('catalogue_products as p',fn($j)=>$j->on('p.id','=','v.product_id')->on('p.business_id','=','v.business_id'))->join('catalogue_categories as c',fn($j)=>$j->on('c.id','=','p.category_id')->on('c.business_id','=','p.business_id'))
   ->leftJoin('branch_inventory as s',fn($j)=>$j->on('s.variant_id','=','v.id')->on('s.business_id','=','v.business_id')->where('s.branch_id',$b->id))->where('v.business_id',$business);
  if(!self::manager($r,$business))$q->where('p.status','active')->where('c.status','active')->where('v.status','active');
  return $q;
 }
 public static function statusSql(Branch $b): string {
  $active=$b->status==='active'?'1=1':'1=0';return "CASE WHEN NOT ($active AND p.status='active' AND c.status='active' AND v.status='active') THEN 'unavailable' WHEN s.id IS NULL THEN 'untracked' WHEN s.quantity=0 THEN 'out_of_stock' WHEN s.quantity<=s.low_stock_threshold THEN 'low_stock' ELSE 'in_stock' END";
 }
 public static function columns(): array {return ['v.id as variant_id','v.product_id','v.sku','v.barcode','v.size','v.colour','v.status as variant_status','p.name as product_name','p.brand','p.status as product_status','c.name as category_name','c.status as category_status','s.id as inventory_id','s.quantity','s.low_stock_threshold','s.version as version'];}
 public static function item($row,Branch $b): array {$d=(array)$row;foreach(['quantity','low_stock_threshold'] as $f)$d[$f]=$d[$f]===null?null:(int)$d[$f];$d['version']=(int)($d['version']??0);$d['tracked']=$d['inventory_id']!==null;$d['available']=$b->status==='active'&&$d['product_status']==='active'&&$d['category_status']==='active'&&$d['variant_status']==='active'&&$d['tracked']&&$d['quantity']>0;return $d;}
 public static function itemQuery(Request $r,string $business,Branch $b,string $variant) {return self::query($r,$business,$b)->where('v.id',$variant)->select(self::columns())->selectRaw(self::statusSql($b).' as stock_status')->firstOrFail();}
}
