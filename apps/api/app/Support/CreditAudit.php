<?php
namespace App\Support;
use App\Models\{Business,CreditAccount,CreditEntry,CreditReservation};
use Illuminate\Support\Facades\DB;
final class CreditAudit {
 public static function inspect(string $business): array {
  return DB::transaction(function()use($business){
   Business::whereKey($business)->lockForUpdate()->firstOrFail();$w=CreditAccount::whereKey($business)->lockForUpdate()->firstOrFail();$holds=CreditReservation::where('business_id',$business)->get()->keyBy('id');$errors=[];$states=[];$available=0;$reserved=0;$seq=0;
   $error=function(string $message)use(&$errors){if(count($errors)<100)$errors[]=$message;};
   foreach(CreditEntry::where('business_id',$business)->orderBy('wallet_version')->cursor() as $e){
    $seq++;if($e->wallet_version!==$seq)$error('Ledger sequence gap at entry '.$seq.'.');$n=$e->credits;if($n<1||$n>CreditWallet::MAX_OPERATION)$error('Invalid credit amount at version '.$e->wallet_version.'.');
    $expected=match($e->kind){'grant'=>[$n,0],'revoke'=>[-$n,0],'reserve'=>[-$n,$n],'start'=>[0,0],'capture'=>[0,-$n],'release','expire'=>[$n,-$n],'refund'=>[$n,0],default=>null};
    if($expected!==[$e->available_delta,$e->reserved_delta])$error('Ledger delta mismatch at version '.$e->wallet_version.'.');
    if(in_array($e->kind,['grant','revoke'],true)){if($e->reservation_id!==null||!$e->reference)$error('Invalid adjustment linkage at version '.$e->wallet_version.'.');}
    else {
     $h=$holds[$e->reservation_id]??null;if(!$h||$h->credits!==$n)$error('Reservation amount/link mismatch at version '.$e->wallet_version.'.');
     $current=$states[$e->reservation_id]??null;$from=['reserve'=>[null],'start'=>['reserved'],'capture'=>['processing'],'release'=>['reserved','processing'],'expire'=>['reserved'],'refund'=>['captured']][$e->kind]??[];
     if(!in_array($current,$from,true))$error('Invalid reservation lifecycle at version '.$e->wallet_version.'.');
     $states[$e->reservation_id]=['reserve'=>'reserved','start'=>'processing','capture'=>'captured','release'=>'released','expire'=>'expired','refund'=>'refunded'][$e->kind]??'invalid';
    }
    $available+=$e->available_delta;$reserved+=$e->reserved_delta;
    if($available<0||$reserved<0||$available+$reserved>CreditWallet::MAX_BALANCE)$error('Ledger balance out of range at version '.$e->wallet_version.'.');
    if($e->available_after!==$available||$e->reserved_after!==$reserved)$error('Ledger running balance mismatch at version '.$e->wallet_version.'.');
   }
   if($w->version!==$seq||$w->available!==$available||$w->reserved!==$reserved)$error('Wallet does not match the ledger.');
   $held=0;foreach($holds as $h){if(($states[$h->id]??null)!==$h->status)$error('Reservation state does not match the ledger.');if(in_array($h->status,['reserved','processing'],true))$held+=$h->credits;}
   if($held!==$w->reserved)$error('Held credits do not match open reservations.');
   return ['consistent'=>!$errors,'business_id'=>$business,'available'=>$w->available,'reserved'=>$w->reserved,'wallet_version'=>$w->version,'ledger_entries'=>$seq,'reservations'=>$holds->count(),'errors'=>$errors];
  },3);
 }
}
