<?php
namespace App\Support;
use App\Models\Branch;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class StaffInvitations
{
    public static function token(string $token, bool $lock = false): StaffInvitation
    {
        $query = StaffInvitation::where('token_hash',hash('sha256',$token));
        $invite = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($invite && $invite->state()==='pending',410,'This invitation is unavailable, expired or already used. Ask your shop owner for a new invitation.');
        $query = DB::table('business_memberships')->where('business_id',$invite->business_id)->where('user_id',$invite->invited_by)->where('status','active');
        $issuer = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($issuer && in_array('members.manage',WorkspaceAccess::permissions($issuer->role),true),410,'This invitation is no longer available. Contact your shop owner.');
        return $invite;
    }
    public static function branchIds(StaffInvitation $invite): array
    {
        return DB::table('staff_invitation_branches')->where('business_id',$invite->business_id)->where('invitation_id',$invite->id)->pluck('branch_id')->all();
    }
    public static function validateBranches(string $business, string $role, array $ids): void
    {
        abort_if($role==='admin' && count($ids)>0,422,'Admins already access all branches. Remove individual branch selections.');
        abort_if(Branch::where('business_id',$business)->where('status','active')->whereIn('id',$ids)->lockForUpdate()->get(['id'])->count()!==count($ids),422,'Choose only active branches from this business. An invited branch may have changed; ask the owner to issue a new invitation.');
    }
    public static function attach(StaffInvitation $invite, User $user): void
    {
        $member=DB::table('business_memberships')->where('business_id',$invite->business_id)->where('user_id',$user->id)->lockForUpdate()->first();
        abort_if($member && ($member->role==='owner' || $member->status==='active'),409,'This account already has active access. Ask the owner to review the existing membership.');
        Entitlements::seat($invite->business_id,$user->email);
        $ids=self::branchIds($invite);self::validateBranches($invite->business_id,$invite->role,$ids);
        $before=$member?['role'=>$member->role,'status'=>$member->status,'version'=>(int)$member->version]:null;
        $after=['role'=>$invite->role,'status'=>'active','version'=>$member?(int)$member->version+1:1];
        if($member)DB::table('business_memberships')->where('id',$member->id)->update($after+['updated_at'=>now()]);
        else DB::table('business_memberships')->insert($after+['business_id'=>$invite->business_id,'user_id'=>$user->id,'created_at'=>now(),'updated_at'=>now()]);
        $old=DB::table('branch_memberships')->where('business_id',$invite->business_id)->where('user_id',$user->id)->pluck('branch_id')->all();
        DB::table('branch_memberships')->where('business_id',$invite->business_id)->where('user_id',$user->id)->delete();
        foreach($ids as $id)DB::table('branch_memberships')->insert(['business_id'=>$invite->business_id,'branch_id'=>$id,'user_id'=>$user->id,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('branches')->where('business_id',$invite->business_id)->whereIn('id',array_unique(array_merge($old,$ids)))->increment('version',1,['updated_at'=>now()]);
        DB::table('workspace_access_events')->insert(['business_id'=>$invite->business_id,'actor_user_id'=>$invite->invited_by,'target_user_id'=>$user->id,'action'=>'invitation_accepted','before_state'=>$before?json_encode($before):null,'after_state'=>json_encode($after),'created_at'=>now()]);
        $invite->forceFill(['accepted_at'=>now(),'version'=>$invite->version+1])->save();
    }
    public static function user(User $user): array { return ['id'=>$user->id,'name'=>$user->name,'email'=>$user->email,'email_verified_at'=>$user->email_verified_at]; }
}
