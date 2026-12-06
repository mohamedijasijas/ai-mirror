<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\{CreditEntry,CreditReservation};
use App\Support\{CreditWallet,WorkspaceAccess};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class CreditController extends Controller {
 public function show(Request $r,string $business){WorkspaceAccess::business($r,$business,'settings.update');return response()->json(['wallet'=>CreditWallet::summary($business)]);}
 public function ledger(Request $r,string $business){WorkspaceAccess::business($r,$business,'settings.update');$d=$r->validate(['kind'=>['nullable',Rule::in(array_merge(['all'],CreditWallet::KINDS))]],[],['kind'=>__('Transaction type')]);$q=CreditEntry::where('business_id',$business);if(($d['kind']??'all')!=='all')$q->where('kind',$d['kind']);$p=$q->orderByDesc('wallet_version')->paginate(20);return response()->json(['entries'=>$p->items(),'page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total()]);}
 public function reservations(Request $r,string $business){WorkspaceAccess::business($r,$business,'settings.update');$d=$r->validate(['status'=>['nullable',Rule::in(array_merge(['all'],CreditWallet::STATES))]],[],['status'=>__('Reservation status')]);$q=CreditReservation::where('business_id',$business);if(($d['status']??'all')!=='all')$q->where('status',$d['status']);$p=$q->orderByDesc('created_at')->orderByDesc('id')->paginate(20);return response()->json(['reservations'=>$p->getCollection()->map(fn($h)=>$this->row($h)),'page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total()]);}
 private function row(CreditReservation $h): array {return $h->toArray()+['awaiting_expiry'=>$h->status==='reserved'&&$h->expires_at->lte(now())];}
 public function reservation(Request $r,string $business,string $reservation){WorkspaceAccess::business($r,$business,'settings.update');return response()->json(['reservation'=>$this->row(CreditReservation::where('business_id',$business)->whereKey($reservation)->firstOrFail())]);}
}
