<?php
namespace App\Support;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
final class BranchAccess
{
    public static function query(Request $request, string $business): Builder
    {
        $workspace = WorkspaceAccess::business($request, $business, 'branches.view');
        $query = Branch::where('business_id', $business);
        if (!in_array($workspace->pivot->role, ['owner','admin'], true)) {
            $query->where('status', 'active')->whereExists(function ($q) use ($request, $business) {
                $q->selectRaw('1')->from('branch_memberships')->whereColumn('branch_memberships.branch_id', 'branches.id')->where('branch_memberships.business_id', $business)->where('branch_memberships.user_id', $request->user()->id);
            });
        }
        return $query;
    }
    public static function branch(Request $request, string $business, string $id): Branch { return self::query($request, $business)->whereKey($id)->firstOrFail(); }
    public static function canManage(Request $request, string $business): bool
    {
        return in_array('branches.manage', WorkspaceAccess::permissions(WorkspaceAccess::business($request, $business)->pivot->role), true);
    }
    public static function authorizeUpdate(Request $request, string $business, string $id): Branch
    {
        $branch = self::branch($request, $business, $id);
        $permissions = WorkspaceAccess::permissions(WorkspaceAccess::business($request, $business)->pivot->role);
        abort_unless(in_array('branches.manage', $permissions, true) || in_array('branches.update_assigned', $permissions, true), 403);
        return $branch;
    }
}
