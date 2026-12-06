<?php
namespace App\Support;
use App\Models\Business;
use Illuminate\Http\Request;
final class WorkspaceAccess
{
    public const LABELS = ['owner' => 'Owner', 'admin' => 'Admin', 'branch_manager' => 'Branch Manager', 'sales_staff' => 'Sales Staff'];
    public const PERMISSIONS = [
        'media.capture' => 'Record consent and manage own private photos in accessible branches',
        'media.manage' => 'Manage private photos from all recorders in accessible branches',
        'inventory.view' => 'View stock in accessible branches',
        'inventory.manage' => 'Adjust stock and view history in all branches',
        'inventory.adjust_assigned' => 'Adjust stock and view history in assigned branches',
        'catalogue.view' => 'View the business catalogue',
        'catalogue.manage' => 'Manage categories, products and variants',
        'workspace.view' => 'View and select workspace',
        'settings.update' => 'Edit business settings',
        'members.view' => 'View workspace members',
        'members.manage' => 'Grant, change and revoke member access',
        'access_audit.view' => 'View access change history',
        'branches.view' => 'View accessible branches',
        'branches.manage' => 'Create branches, manage status and assignments',
        'branches.update_assigned' => 'Edit assigned branch contact details and hours',
    ];
    private const GRANTS = [
        'owner' => ['media.capture', 'media.manage', 'inventory.view', 'inventory.manage', 'catalogue.view', 'catalogue.manage', 'workspace.view', 'settings.update', 'members.view', 'members.manage', 'access_audit.view', 'branches.view', 'branches.manage'],
        'admin' => ['media.capture', 'media.manage', 'inventory.view', 'inventory.manage', 'catalogue.view', 'catalogue.manage', 'workspace.view', 'settings.update', 'members.view', 'branches.view', 'branches.manage'],
        'branch_manager' => ['media.capture', 'inventory.view', 'inventory.adjust_assigned', 'catalogue.view', 'workspace.view', 'branches.view', 'branches.update_assigned'],
        'sales_staff' => ['media.capture', 'inventory.view', 'catalogue.view', 'workspace.view', 'branches.view'],
    ];
    public static function permissions(string $role): array { return self::GRANTS[$role] ?? []; }
    public static function business(Request $request, string $id, string $permission = 'workspace.view'): Business
    {
        $business = $request->user()->businesses()->wherePivot('status', 'active')->where('businesses.id', $id)->firstOrFail();
        abort_unless(in_array($permission, self::permissions($business->pivot->role), true), 403, 'Your workspace role does not allow this action.');
        return $business;
    }
    public static function matrix(): array
    {
        return array_map(fn ($key) => ['key' => $key, 'label' => self::LABELS[$key], 'permissions' => self::permissions($key)], array_keys(self::LABELS));
    }
}
