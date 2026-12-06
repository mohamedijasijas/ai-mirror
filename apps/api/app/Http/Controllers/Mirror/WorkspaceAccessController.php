<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Support\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class WorkspaceAccessController extends Controller
{
    public function show(Request $request, string $business)
    {
        $item = WorkspaceAccess::business($request, $business);
        $permissions = WorkspaceAccess::permissions($item->pivot->role);
        $members = null;
        if (in_array('members.view', $permissions, true)) {
            $page = $item->members()->orderBy('users.name')->orderBy('users.id')->paginate(15);
            $members = ['data' => $page->getCollection()->map(fn ($user) => $this->member($user)), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()];
        }
        return response()->json(['business' => ['id' => $item->id, 'name' => $item->name], 'current_role' => $item->pivot->role, 'permissions' => $permissions, 'permission_labels' => WorkspaceAccess::PERMISSIONS, 'roles' => WorkspaceAccess::matrix(), 'members' => $members]);
    }
    public function store(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'members.manage');
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'role' => ['required', Rule::in(['admin', 'branch_manager', 'sales_staff'])]]);
        return DB::transaction(function () use ($request, $business, $data) {
            Business::whereKey($business)->lockForUpdate()->firstOrFail();
            WorkspaceAccess::business($request, $business, 'members.manage');
            $user = User::where('email', $data['email'])->whereNotNull('email_verified_at')->first();
            if (!$user) throw ValidationException::withMessages(['email' => 'Use the exact email of an existing, verified account.']);
            if (DB::table('business_memberships')->where('business_id', $business)->where('user_id', $user->id)->exists()) abort(409, 'This account already has a membership. Edit or reactivate that membership instead.');
            \App\Support\Entitlements::seat($business,$user->email);
            $after = ['role' => $data['role'], 'status' => 'active', 'version' => 1];
            DB::table('business_memberships')->insert(array_merge($after, ['business_id' => $business, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]));
            $this->audit($business, $request->user()->id, $user->id, 'access_granted', null, $after);
            return response()->json(['message' => 'Workspace access granted.'], 201);
        }, 3);
    }
    public function update(Request $request, string $business, string $user)
    {
        WorkspaceAccess::business($request, $business, 'members.manage');
        $data = $request->validate(['role' => ['required', Rule::in(['admin', 'branch_manager', 'sales_staff'])], 'status' => ['required', Rule::in(['active', 'inactive'])], 'version' => ['required', 'integer', 'min:1']]);
        return DB::transaction(function () use ($request, $business, $user, $data) {
            Business::whereKey($business)->lockForUpdate()->firstOrFail();
            WorkspaceAccess::business($request, $business, 'members.manage');
            $target = DB::table('business_memberships')->where('business_id', $business)->where('user_id', $user)->first();
            abort_unless($target, 404);
            abort_if($target->role === 'owner' || (string) $request->user()->id === $user, 403, 'Owner access is protected. Ownership transfer is not available in this module.');
            abort_if((int) $target->version !== (int) $data['version'], 409, 'Access changed since you opened this form. Reload the member list.');
            if ($data['status'] === 'active') abort_unless(User::whereKey($user)->whereNotNull('email_verified_at')->exists(), 422, 'The account must verify its email before access can be activated.');
            $before = ['role' => $target->role, 'status' => $target->status, 'version' => (int) $target->version];
            if ($data['role'] === $before['role'] && $data['status'] === $before['status']) return response()->json(['message' => 'No access changes were needed.']);
            if ($before['status'] !== 'active' && $data['status'] === 'active') \App\Support\Entitlements::seat($business,User::findOrFail($user)->email);
            $after = ['role' => $data['role'], 'status' => $data['status'], 'version' => $before['version'] + 1];
            DB::table('business_memberships')->where('id', $target->id)->update(array_merge($after, ['updated_at' => now()]));
            // Role changes and business revocation remove branch assignments; reactivation requires explicit assignment.
            if ($after['status'] === 'inactive' || $before['role'] !== $after['role']) {
                $branchIds = DB::table('branch_memberships')->where('business_id', $business)->where('user_id', $user)->pluck('branch_id');
                DB::table('branches')->where('business_id', $business)->whereIn('id', $branchIds)->increment('version', 1, ['updated_at' => now()]);
                DB::table('branch_memberships')->where('business_id', $business)->where('user_id', $user)->delete();
            }
            $this->audit($business, $request->user()->id, (int) $user, 'access_updated', $before, $after);
            return response()->json(['message' => $after['status'] === 'inactive' ? 'Workspace access revoked.' : 'Workspace access updated.']);
        }, 3);
    }
    public function events(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'access_audit.view');
        $page = DB::table('workspace_access_events as events')->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')->leftJoin('users as targets', 'targets.id', '=', 'events.target_user_id')->where('events.business_id', $business)->orderByDesc('events.id')->select('events.*', 'actors.name as actor_name', 'targets.name as target_name')->paginate(15);
        $rows = $page->getCollection()->map(function ($row) {
            return ['id' => $row->id, 'actor_user_id' => $row->actor_user_id, 'target_user_id' => $row->target_user_id, 'actor_name' => $row->actor_name, 'target_name' => $row->target_name, 'action' => $row->action, 'before' => $row->before_state ? json_decode($row->before_state, true) : null, 'after' => json_decode($row->after_state, true), 'created_at' => $row->created_at];
        });
        return response()->json(['events' => $rows, 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
    }
    private function member(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->pivot->role, 'status' => $user->pivot->status, 'version' => (int) $user->pivot->version];
    }
    private function audit(string $business, int $actor, int $target, string $action, ?array $before, array $after): void
    {
        DB::table('workspace_access_events')->insert(['business_id' => $business, 'actor_user_id' => $actor, 'target_user_id' => $target, 'action' => $action, 'before_state' => $before === null ? null : json_encode($before), 'after_state' => json_encode($after), 'created_at' => now()]);
    }
}
