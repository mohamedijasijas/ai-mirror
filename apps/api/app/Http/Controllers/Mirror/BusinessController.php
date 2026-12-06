<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Support\WorkspaceAccess;
use App\Support\BusinessBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class BusinessController extends Controller
{
    private function owned(Request $request, string $id): Business
    {
        // Re-check active membership for every request, including a previously selected workspace.
        return WorkspaceAccess::business($request, $id);
    }
    private function serialize(Business $business): array
    {
        return array_merge(['id' => $business->id, 'name' => $business->name, 'timezone' => $business->timezone, 'currency' => $business->currency, 'role' => $business->pivot->role, 'permissions' => WorkspaceAccess::permissions($business->pivot->role)], BusinessBranding::card($business));
    }
    public function index(Request $request)
    {
        $businesses = $request->user()->businesses()->wherePivot('status', 'active')->wherePivotIn('role', array_keys(WorkspaceAccess::LABELS))->orderBy('businesses.created_at')->get();
        $selected = $request->session()->get('mirror_business_id');
        if (!$businesses->contains('id', $selected)) { $request->session()->forget('mirror_business_id'); $selected = null; }
        return response()->json(['businesses' => $businesses->map(fn ($business) => $this->serialize($business)), 'selected_business_id' => $selected]);
    }
    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'timezone' => ['required', 'timezone'], 'currency' => ['required', 'in:LKR,USD,EUR,GBP,INR,AUD,AED']]);
        $business = DB::transaction(function () use ($request, $data) {
            $business = Business::create($data);
            $request->user()->businesses()->attach($business->id, ['role' => 'owner', 'status' => 'active']);
            return $business;
        });
        return response()->json(['business' => $this->serialize($this->owned($request, $business->id))], 201);
    }
    public function show(Request $request, string $business) { return response()->json(['business' => $this->serialize($this->owned($request, $business))]); }
    public function update(Request $request, string $business)
    {
        $item = WorkspaceAccess::business($request, $business, 'settings.update');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'timezone' => ['required', 'timezone'], 'currency' => ['required', 'in:LKR,USD,EUR,GBP,INR,AUD,AED']]);
        return DB::transaction(function () use ($request, $business, $data) {
            Business::whereKey($business)->lockForUpdate()->firstOrFail();
            $item = WorkspaceAccess::business($request, $business, 'settings.update');
            $item->forceFill($data);
            if ($item->isDirty()) $item->forceFill(['branding_version' => $item->branding_version + 1, 'setup_confirmed_at' => null])->save();
            return response()->json(['business' => $this->serialize($item)]);
        });
    }
    public function select(Request $request, string $business)
    {
        $item = $this->owned($request, $business);
        $request->session()->put('mirror_business_id', $item->id);
        return response()->json(['business' => $this->serialize($item)]);
    }
    public function current(Request $request)
    {
        $id = $request->session()->get('mirror_business_id');
        if (!$id) return response()->json(['message' => 'Select a workspace first.'], 409);
        return response()->json(['business' => $this->serialize($this->owned($request, $id))]);
    }
}
