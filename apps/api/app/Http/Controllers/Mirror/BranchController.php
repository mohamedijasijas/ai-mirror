<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Business;
use App\Support\BranchAccess;
use App\Support\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class BranchController extends Controller
{
    public const DAYS = ['mon','tue','wed','thu','fri','sat','sun'];
    private function memberships(string $business, ?string $branch = null)
    {
        $query = DB::table('business_memberships as membership')->join('users', 'users.id', '=', 'membership.user_id')->where('membership.business_id', $business)->where('membership.status', 'active')->whereIn('membership.role', ['branch_manager','sales_staff'])->whereNotNull('users.email_verified_at');
        if ($branch) $query->join('branch_memberships as assignment', function ($join) use ($branch, $business) { $join->on('assignment.user_id', '=', 'membership.user_id')->where('assignment.branch_id', $branch)->where('assignment.business_id', $business); });
        return $query;
    }
    private function data(Request $request, Branch $branch, bool $details = false): array
    {
        $manage = BranchAccess::canManage($request, $branch->business_id);
        $role = WorkspaceAccess::business($request, $branch->business_id)->pivot->role;
        $members = $this->memberships($branch->business_id, $branch->id)->orderBy('users.name')->get(['users.id','users.name','membership.role']);
        $result = ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code, 'address' => $branch->address, 'phone' => $branch->phone, 'email' => $branch->email, 'timezone' => $branch->timezone, 'opening_hours' => $branch->opening_hours, 'status' => $branch->status, 'version' => $branch->version,
            'manager_names' => $members->where('role', 'branch_manager')->pluck('name')->values(), 'assigned_count' => $members->count(), 'can_edit' => $manage || $role === 'branch_manager', 'can_manage' => $manage];
        if ($details) $result['assignments'] = ($manage || $role === 'branch_manager') ? $members : null;
        return $result;
    }
    public function index(Request $request, string $business)
    {
        $workspace = WorkspaceAccess::business($request, $business, 'branches.view');
        $filters = $request->validate(['q' => ['nullable','string','max:100'], 'status' => ['nullable', Rule::in(['all','active','inactive'])]]);
        $query = BranchAccess::query($request, $business);
        if (!empty($filters['q'])) $query->where(function ($q) use ($filters) { $q->where('name','like','%'.$filters['q'].'%')->orWhere('code','like','%'.$filters['q'].'%'); });
        if (($filters['status'] ?? 'all') !== 'all') $query->where('status', $filters['status']);
        $page = $query->orderBy('name')->orderBy('id')->paginate(12);
        return response()->json(['business' => ['id' => $workspace->id, 'name' => $workspace->name, 'timezone' => $workspace->timezone], 'can_manage' => BranchAccess::canManage($request, $business), 'branches' => $page->getCollection()->map(fn ($branch) => $this->data($request, $branch)), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
    }
    private function validated(Request $request, string $business, ?Branch $branch = null): array
    {
        $manage = BranchAccess::canManage($request, $business);
        if ($manage && is_string($request->input('code'))) $request->merge(['code' => Str::upper(trim($request->input('code')))]);
        $rules = [
            'name' => $manage ? ['required','string','max:120'] : ['prohibited'],
            'code' => $manage ? ['required','string','max:24','regex:/^[A-Z0-9][A-Z0-9_-]*$/',Rule::unique('branches','code')->where('business_id',$business)->ignore($branch?->id)] : ['prohibited'],
            'status' => $manage ? ['required',Rule::in(['active','inactive'])] : ['prohibited'],
            'address' => ['required','string','max:500'], 'phone' => ['nullable','string','max:32','regex:/^\+?[0-9][0-9 ()-]{5,30}$/'], 'email' => ['nullable','email','max:254'], 'timezone' => ['required','timezone'],
            'opening_hours' => ['required','array:mon,tue,wed,thu,fri,sat,sun','required_array_keys:mon,tue,wed,thu,fri,sat,sun'],
        ];
        if ($branch) $rules['version'] = ['required','integer','min:1'];
        foreach (self::DAYS as $day) {
            $rules['opening_hours.'.$day] = ['required','array:closed,opens,closes'];
            $rules['opening_hours.'.$day.'.closed'] = ['required','boolean'];
            $rules['opening_hours.'.$day.'.opens'] = ['nullable','date_format:H:i'];
            $rules['opening_hours.'.$day.'.closes'] = ['nullable','date_format:H:i'];
        }
        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request) {
            foreach (self::DAYS as $day) {
                $hours = $request->input('opening_hours.'.$day);
                if (is_array($hours) && array_key_exists('closed',$hours) && !$hours['closed']) {
                    if (empty($hours['opens']) || empty($hours['closes']) || $hours['closes'] <= $hours['opens']) $validator->errors()->add('opening_hours.'.$day, 'Open days need a closing time later than the opening time. Overnight hours are not supported yet.');
                }
            }
        });
        $data = $validator->validate();
        if (!$manage) unset($data['name'], $data['code'], $data['status']);
        foreach (self::DAYS as $day) if ($data['opening_hours'][$day]['closed']) $data['opening_hours'][$day] = ['closed' => true, 'opens' => null, 'closes' => null];
        return $data;
    }
    public function store(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'branches.manage');
        $data = $this->validated($request, $business);
        return DB::transaction(function () use ($request, $business, $data) {
            Business::whereKey($business)->lockForUpdate()->firstOrFail(); WorkspaceAccess::business($request,$business,'branches.manage');
            abort_if(Branch::where('business_id',$business)->where('code',$data['code'])->exists(), 409, 'Branch code already exists.');
            \App\Support\Entitlements::capacity($business,'branches');
            $branch = new Branch($data); $branch->business_id = $business; $branch->save(); $branch->refresh();
            return response()->json(['branch' => $this->data($request,$branch,true)], 201);
        }, 3);
    }
    public function show(Request $request, string $business, string $branch) { return response()->json(['branch' => $this->data($request,BranchAccess::branch($request,$business,$branch),true)]); }
    public function update(Request $request, string $business, string $branch)
    {
        $item = BranchAccess::authorizeUpdate($request,$business,$branch);
        $data = $this->validated($request,$business,$item); $version = (int) $data['version']; unset($data['version']);
        return DB::transaction(function () use ($request,$business,$branch,$data,$version) {
            Business::whereKey($business)->lockForUpdate()->firstOrFail(); $item = BranchAccess::authorizeUpdate($request,$business,$branch);
            abort_if($item->version !== $version,409,'Branch changed in another tab. Reload before saving.');
            if (isset($data['code'])) abort_if(Branch::where('business_id',$business)->where('code',$data['code'])->where('id','!=',$branch)->exists(),409,'Branch code already exists.');
            $item->fill($data); if ($item->isDirty()) { $item->version++; $item->save(); }
            return response()->json(['branch' => $this->data($request,$item,true)]);
        }, 3);
    }
    public function candidates(Request $request, string $business)
    {
        WorkspaceAccess::business($request,$business,'branches.manage');
        $data = $request->validate(['q' => ['nullable','string','max:100']]); $query = $this->memberships($business);
        if (!empty($data['q'])) $query->where(function ($q) use ($data) { $q->where('users.name','like','%'.$data['q'].'%')->orWhere('users.email','like','%'.$data['q'].'%'); });
        $page = $query->orderBy('users.name')->orderBy('users.id')->paginate(15,['users.id','users.name','users.email','membership.role']);
        return response()->json(['members' => $page->items(),'page' => $page->currentPage(),'last_page' => $page->lastPage(),'total' => $page->total()]);
    }
    public function assignments(Request $request, string $business, string $branch)
    {
        WorkspaceAccess::business($request,$business,'branches.manage'); BranchAccess::branch($request,$business,$branch);
        $data = $request->validate(['version' => ['required','integer','min:1'],'user_ids' => ['present','array','max:200'],'user_ids.*' => ['required','integer','min:1','distinct']]);
        return DB::transaction(function () use ($request,$business,$branch,$data) {
            Business::whereKey($business)->lockForUpdate()->firstOrFail(); WorkspaceAccess::business($request,$business,'branches.manage');
            $item = BranchAccess::branch($request,$business,$branch);
            abort_if($item->version !== (int) $data['version'],409,'Branch assignments changed. Reload before saving.');
            $ids = array_map('intval',$data['user_ids']); sort($ids);
            abort_if($this->memberships($business)->whereIn('users.id',$ids)->count() !== count($ids),422,'Assign only active, verified Branch Managers or Sales Staff from this business.');
            $current = DB::table('branch_memberships')->where('business_id',$business)->where('branch_id',$branch)->pluck('user_id')->map(fn ($id) => (int) $id)->all(); sort($current);
            if ($current !== $ids) {
                DB::table('branch_memberships')->where('business_id',$business)->where('branch_id',$branch)->delete();
                foreach ($ids as $id) DB::table('branch_memberships')->insert(['business_id'=>$business,'branch_id'=>$branch,'user_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
                $item->version++; $item->save();
            }
            return response()->json(['branch' => $this->data($request,$item,true)]);
        }, 3);
    }
}
