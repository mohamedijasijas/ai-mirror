<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\BusinessPlanEvent;
use App\Support\{Entitlements,WorkspaceAccess};
use Illuminate\Http\Request;
class PlanController extends Controller {
 public function show(Request $r,string $business){WorkspaceAccess::business($r,$business,'settings.update');return response()->json(Entitlements::overview($business));}
 public function events(Request $r,string $business){WorkspaceAccess::business($r,$business,'settings.update');$p=BusinessPlanEvent::where('business_id',$business)->orderByDesc('created_at')->orderByDesc('id')->paginate(15);return response()->json(['events'=>$p->items(),'page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total()]);}
}
