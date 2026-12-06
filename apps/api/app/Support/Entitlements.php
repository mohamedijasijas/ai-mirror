<?php
namespace App\Support;
use App\Models\{BusinessPlan,BusinessPlanEvent};
use Illuminate\Support\Facades\DB;
final class Entitlements {
 public const RESOURCES=['branches'=>'Stored branches','products'=>'Stored products','staff_seats'=>'Staff seats'];
 public const FEATURES=['bulk_import'=>'CSV import','bulk_export'=>'CSV export','inventory_changes'=>'Inventory changes','ai_reference_uploads'=>'AI reference uploads'];
 public static function definition(string $code): ?array {
  $p=config('plans.catalog.'.$code);if(!is_array($p)||!is_string($p['name']??null))return null;
  foreach(self::RESOURCES as $k=>$label)if(!is_int($p['limits'][$k]??null)||$p['limits'][$k]<0)return null;
  foreach(self::FEATURES as $k=>$label)if(!is_bool($p['features'][$k]??null))return null;return $p;
 }
 public static function initialize(string $business): void {
  $code=config('plans.default_plan','development');$p=self::definition($code);$dev=$code==='development';$days=(int)config('plans.trial_days',14);
  $row=BusinessPlan::create(['business_id'=>$business,'plan_code'=>$p?$code:'unassigned','status'=>$p&&($dev||$days>0)?($dev?'active':'trialing'):'cancelled','starts_at'=>now(),'ends_at'=>!$dev&&$days>0?now()->addDays($days):null,'version'=>1,'source'=>'default']);
  BusinessPlanEvent::create(['business_id'=>$business,'operator'=>'system:registration','reason'=>'Default workspace access','before_state'=>null,'after_state'=>self::state($row),'created_at'=>now()]);
 }
 public static function state(BusinessPlan $p): array {return ['plan_code'=>$p->plan_code,'status'=>$p->status,'starts_at'=>$p->starts_at?->toIso8601String(),'ends_at'=>$p->ends_at?->toIso8601String(),'version'=>$p->version,'source'=>$p->source];}
 public static function access(string $business): array {
  $row=BusinessPlan::where('business_id',$business)->first();$definition=$row?self::definition($row->plan_code):null;$status='setup_required';
  if($row&&$definition){
   if($row->plan_code==='development'&&!in_array(config('app.env'),['local','testing'],true))$status='setup_required';
   elseif(!in_array($row->status,['active','trialing','paused','cancelled'],true))$status='setup_required';
   elseif(in_array($row->status,['paused','cancelled'],true))$status=$row->status;
   elseif(!$row->starts_at||$row->starts_at->isFuture())$status='scheduled';
   elseif(($row->status==='trialing'&&!$row->ends_at)||($row->plan_code!=='development'&&!$row->ends_at))$status='setup_required';
   elseif($row->ends_at&&$row->ends_at->lte(now()))$status='expired';else $status=$row->status;
  }
  $allowed=in_array($status,['active','trialing'],true);
  return ['assignment'=>$row,'definition'=>$definition,'effective_status'=>$status,'writable'=>$allowed];
 }
 public static function writable(string $business): void {abort_unless(self::access($business)['writable'],403,'Your plan is inactive. Existing records remain available; contact your administrator.');}
 public static function allows(string $business,string $feature): bool {$a=self::access($business);return $a['writable']&&array_key_exists($feature,self::FEATURES)&&($a['definition']['features'][$feature]??false)===true;}
 public static function feature(string $business,string $feature): void {self::writable($business);abort_unless(self::allows($business,$feature),403,'This feature requires a different plan. Review Plans & usage.');}
 public static function seats(string $business): array {
  $emails=DB::table('business_memberships as m')->join('users as u','u.id','=','m.user_id')->where('m.business_id',$business)->where('m.status','active')->pluck('u.email')->all();
  $pending=DB::table('staff_invitations as i')->where('i.business_id',$business)->whereNull('i.accepted_at')->whereNull('i.revoked_at')->where('i.expires_at','>',now())->whereExists(function($q)use($business){$q->selectRaw('1')->from('business_memberships as issuer')->whereColumn('issuer.user_id','i.invited_by')->where('issuer.business_id',$business)->where('issuer.status','active')->where('issuer.role','owner');})->pluck('i.email')->all();
  return array_values(array_unique(array_map(fn($e)=>mb_strtolower(trim($e)),array_merge($emails,$pending))));
 }
 public static function used(string $business,string $resource): int {return match($resource){'branches'=>DB::table('branches')->where('business_id',$business)->count(),'products'=>DB::table('catalogue_products')->where('business_id',$business)->count(),'staff_seats'=>count(self::seats($business)),default=>throw new \InvalidArgumentException('Unknown entitlement resource')};}
 /** Call inside the existing business row lock, before any resource writes. */
 public static function capacity(string $business,string $resource,int $additional=1): void {
  self::writable($business);$a=self::access($business);$limit=$a['definition']['limits'][$resource]??null;
  abort_unless(is_int($limit)&&$additional>=0,403,'Plan configuration is unavailable. Contact your administrator.');
  $messages=['branches'=>'This plan has reached its branch limit.','products'=>'This plan has reached its product limit.','staff_seats'=>'This plan has reached its staff seat limit.'];
  abort_if(self::used($business,$resource)+$additional>$limit,403,$messages[$resource]??'Plan configuration is unavailable. Contact your administrator.');
 }
 public static function seat(string $business,string $email): void {self::capacity($business,'staff_seats',in_array(mb_strtolower(trim($email)),self::seats($business),true)?0:1);}
 public static function overview(string $business): array {
  $a=self::access($business);$p=$a['assignment'];$resources=[];foreach(self::RESOURCES as $key=>$label){$used=self::used($business,$key);$limit=$a['definition']['limits'][$key]??0;$resources[$key]=['label'=>$label,'used'=>$used,'limit'=>$limit,'remaining'=>max(0,$limit-$used),'over_limit'=>$used>$limit];}
  $features=[];foreach(self::FEATURES as $key=>$label)$features[$key]=['label'=>$label,'included'=>($a['definition']['features'][$key]??false)===true,'enabled'=>self::allows($business,$key)];
  $catalog=[];foreach(['starter','growth','scale'] as $code)if($d=self::definition($code))$catalog[]=['code'=>$code]+$d;
  return ['assignment'=>$p?self::state($p):null,'plan_name'=>$a['definition']['name']??'Setup required','effective_status'=>$a['effective_status'],'writable'=>$a['writable'],'resources'=>$resources,'features'=>$features,'catalog'=>$catalog];
 }
}
