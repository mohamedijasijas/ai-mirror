<?php
namespace App\Support;
use App\Models\{Business,CreditAccount,CreditEntry,CreditReservation};
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
/** Trusted backend service; no browser may choose credit costs or settlement outcomes. */
final class CreditWallet {
 public const MAX_OPERATION=1000000;public const MAX_BALANCE=1000000000;
 public const KINDS=['grant','revoke','reserve','start','capture','release','expire','refund'];
 public const STATES=['reserved','processing','captured','released','expired','refunded'];
 public static function initialize(string $business): void {CreditAccount::create(['business_id'=>$business,'available'=>0,'reserved'=>0,'version'=>0]);}
 private static function locked(string $business,callable $work) {
  return DB::transaction(function()use($business,$work){Business::whereKey($business)->lockForUpdate()->firstOrFail();$wallet=CreditAccount::whereKey($business)->lockForUpdate()->firstOrFail();self::guard($wallet);return $work($wallet);},3);
 }
 private static function guard(CreditAccount $w): void {
  $last=CreditEntry::where('business_id',$w->business_id)->orderByDesc('wallet_version')->first();
  $valid=$w->available>=0&&$w->reserved>=0&&$w->available+$w->reserved<=self::MAX_BALANCE;
  $valid=$valid&&($w->version===0?(!$last&&$w->available===0&&$w->reserved===0):($last&&$last->wallet_version===$w->version&&$last->available_after===$w->available&&$last->reserved_after===$w->reserved));
  $holds=(int)CreditReservation::where('business_id',$w->business_id)->whereIn('status',['reserved','processing'])->sum('credits');
  abort_unless($valid&&$holds===$w->reserved,409,'Credit wallet is inconsistent. Contact your administrator.');
 }
 private static function entry(CreditAccount $w,string $kind,int $credits,int $available,int $reserved,string $operator,string $reason,?CreditReservation $hold=null,array $extra=[]): CreditEntry {
  $nextAvailable=$w->available+$available;$nextReserved=$w->reserved+$reserved;
  abort_if($nextAvailable<0||$nextReserved<0||$nextAvailable+$nextReserved>self::MAX_BALANCE,409,'Credit balance would exceed its allowed range.');
  $w->available=$nextAvailable;$w->reserved=$nextReserved;$w->version++;$w->save();
  return CreditEntry::create(['business_id'=>$w->business_id,'reservation_id'=>$hold?->id,'kind'=>$kind,'credits'=>$credits,'available_delta'=>$available,'reserved_delta'=>$reserved,'available_after'=>$nextAvailable,'reserved_after'=>$nextReserved,'wallet_version'=>$w->version,'operator'=>$operator,'reason'=>$reason,'created_at'=>now()]+$extra);
 }
 private static function attribution(string $operator,string $reason): array {
  return Validator::make(['operator'=>trim($operator),'reason'=>trim($reason)],['operator'=>['required','string','min:2','max:100','not_regex:/[\x00-\x1F\x7F]/'],'reason'=>['required','string','min:3','max:500','not_regex:/[\x00-\x1F\x7F]/']])->validate();
 }
 public static function adjust(string $business,string $kind,int $credits,int $expectedVersion,string $requestId,string $reference,string $operator,string $reason): array {
  $a=self::attribution($operator,$reason);$reference=Str::upper(trim($reference));$requestId=Str::lower($requestId);
  Validator::make(compact('kind','credits','expectedVersion','requestId','reference'),['kind'=>['required',Rule::in(['grant','revoke'])],'credits'=>['required','integer','min:1','max:'.self::MAX_OPERATION],'expectedVersion'=>['required','integer','min:0'],'requestId'=>['required','uuid'],'reference'=>['required','regex:/^[A-Z0-9][A-Z0-9._:-]{0,119}$/']])->validate();
  $hash=hash('sha256',json_encode([$kind,$credits,$expectedVersion,$reference,$a['operator'],$a['reason']],JSON_THROW_ON_ERROR));
  return self::locked($business,function($w)use($kind,$credits,$expectedVersion,$requestId,$reference,$a,$hash){
   $prior=CreditEntry::where('business_id',$w->business_id)->where('request_id',$requestId)->first();
   if($prior){abort_unless(hash_equals($prior->request_hash??'',$hash),409,'This credit request ID was already used with different values.');return ['entry'=>$prior,'replayed'=>true];}
   abort_if(CreditEntry::where('business_id',$w->business_id)->where('reference',$reference)->exists(),409,'This credit reference is already recorded. Reuse the original request ID for an exact retry.');
   abort_if($w->version!==$expectedVersion,409,'Credit wallet changed. Read the current version before adjusting.');
   abort_if($kind==='revoke'&&$w->available<$credits,409,'Only available credits can be revoked.');
   $entry=self::entry($w,$kind,$credits,$kind==='grant'?$credits:-$credits,0,$a['operator'],$a['reason'],null,['request_id'=>$requestId,'request_hash'=>$hash,'reference'=>$reference]);return ['entry'=>$entry,'replayed'=>false];
  });
 }
 public static function reserve(string $business,string $operationKey,int $credits,string $purpose,string $operator,string $reason,int $minutes=15): array {
  $a=self::attribution($operator,$reason);$operationKey=Str::lower($operationKey);
  Validator::make(compact('operationKey','credits','purpose','minutes'),['operationKey'=>['required','uuid'],'credits'=>['required','integer','min:1','max:'.self::MAX_OPERATION],'purpose'=>['required',Rule::in(['try_on','local_test'])],'minutes'=>['required','integer','min:1','max:1440']])->validate();
  return self::locked($business,function($w)use($operationKey,$credits,$purpose,$a,$minutes){
   $old=CreditReservation::where('business_id',$w->business_id)->where('operation_key',$operationKey)->first();
   if($old){abort_unless($old->credits===$credits&&$old->purpose===$purpose,409,'This processing key was already reserved with different values.');return ['reservation'=>$old,'replayed'=>true];}
   Entitlements::writable($w->business_id);abort_if($w->available<$credits,409,'Insufficient available credits.');
   $hold=CreditReservation::create(['business_id'=>$w->business_id,'operation_key'=>$operationKey,'credits'=>$credits,'purpose'=>$purpose,'status'=>'reserved','expires_at'=>now()->addMinutes($minutes)]);
   self::entry($w,'reserve',$credits,-$credits,$credits,$a['operator'],$a['reason'],$hold);return ['reservation'=>$hold,'replayed'=>false];
  });
 }
 public static function settle(string $business,string $reservation,string $action,string $operator,string $reason): array {
  $a=self::attribution($operator,$reason);Validator::make(compact('reservation','action'),['reservation'=>['required','uuid'],'action'=>['required',Rule::in(['start','capture','release','refund','expire'])]])->validate();
  return self::locked($business,function($w)use($business,$reservation,$action,$a){
   $h=CreditReservation::where('business_id',$w->business_id)->whereKey($reservation)->lockForUpdate()->firstOrFail();
   $next=['start'=>'processing','capture'=>'captured','release'=>'released','refund'=>'refunded','expire'=>'expired'][$action];
   $prior=CreditEntry::where('business_id',$business)->where('reservation_id',$h->id)->where('kind',$action)->first();
   if($prior)return ['reservation'=>$h,'entry'=>$prior,'replayed'=>true];
   $from=['start'=>['reserved'],'capture'=>['processing'],'release'=>['reserved','processing'],'refund'=>['captured'],'expire'=>['reserved']][$action];
   abort_unless(in_array($h->status,$from,true),409,'This credit reservation cannot make that transition.');
   if($action==='start'){Entitlements::writable($business);abort_if($h->expires_at->lte(now()),409,'This undispatched credit reservation has expired.');}
   if($action==='expire')abort_if($h->expires_at->gt(now()),409,'This credit reservation has not expired.');
   $n=$h->credits;[$available,$reserved]=match($action){'start'=>[0,0],'capture'=>[0,-$n],'release','expire'=>[$n,-$n],'refund'=>[$n,0]};
   $h->status=$next;if($action==='start')$h->started_at=now();elseif($action==='refund')$h->refunded_at=now();else $h->settled_at=now();$h->save();
   $entry=self::entry($w,$action,$n,$available,$reserved,$a['operator'],$a['reason'],$h);return ['reservation'=>$h,'entry'=>$entry,'replayed'=>false];
  });
 }
 public static function summary(string $business): array {
  $w=CreditAccount::whereKey($business)->firstOrFail();$holds=CreditReservation::where('business_id',$business);
  return ['available'=>$w->available,'reserved'=>$w->reserved,'total'=>$w->available+$w->reserved,'version'=>$w->version,'reserved_count'=>(clone $holds)->where('status','reserved')->count(),'processing_count'=>(clone $holds)->where('status','processing')->count(),'awaiting_expiry_count'=>(clone $holds)->where('status','reserved')->where('expires_at','<=',now())->count(),'plan_writable'=>Entitlements::access($business)['writable']];
 }
}
