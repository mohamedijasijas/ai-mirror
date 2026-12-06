<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationMail;
use App\Support\StaffInvitations;
use App\Support\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
class StaffInvitationController extends Controller
{
    private function serialized(StaffInvitation $invite): array
    {
        return ['id'=>$invite->id,'email'=>$invite->email,'role'=>$invite->role,'status'=>$invite->state(),'expires_at'=>$invite->expires_at,'accepted_at'=>$invite->accepted_at,'delivery_status'=>$invite->delivery_status,'version'=>$invite->version];
    }
    private function link(string $token): string { return rtrim(config('mirror.frontend_url'),'/').'/?screen=invite#token='.$token; }
    private function deliver(StaffInvitation $invite, string $name, string $token): array
    {
        $status='submitted';
        try { Notification::route('mail',$invite->email)->notify(new StaffInvitationMail($name,WorkspaceAccess::LABELS[$invite->role],$this->link($token))); }
        catch (\Throwable $error) { report($error);$status='failed'; }
        StaffInvitation::whereKey($invite->id)->where('token_hash',hash('sha256',$token))->update(['delivery_status'=>$status]);
        return ['invitation'=>$this->serialized($invite->fresh()),'invite_url'=>$this->link($token)];
    }
    public function index(Request $request,string $business)
    {
        WorkspaceAccess::business($request,$business,'members.manage');
        $filters=$request->validate(['q'=>['nullable','string','max:100']]);$query=StaffInvitation::where('business_id',$business);
        if(!empty($filters['q']))$query->where('email','like','%'.$filters['q'].'%');
        $page=$query->orderByDesc('created_at')->orderByDesc('id')->paginate(15);
        return response()->json(['invitations'=>$page->getCollection()->map(fn($i)=>$this->serialized($i)),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]);
    }
    public function store(Request $request,string $business)
    {
        WorkspaceAccess::business($request,$business,'members.manage');
        if(is_string($request->input('email')))$request->merge(['email'=>Str::lower(trim($request->input('email')))]);
        $data=$request->validate(['email'=>['required','email','max:254'],'role'=>['required',Rule::in(['admin','branch_manager','sales_staff'])],'branch_ids'=>['present','array','max:200'],'branch_ids.*'=>['required','uuid','distinct']]);
        $token=bin2hex(random_bytes(32));
        [$invite,$name]=DB::transaction(function()use($request,$business,$data,$token){
            Business::whereKey($business)->lockForUpdate()->firstOrFail();$workspace=WorkspaceAccess::business($request,$business,'members.manage');
            StaffInvitations::validateBranches($business,$data['role'],$data['branch_ids']);
            $member=DB::table('business_memberships')->join('users','users.id','=','business_memberships.user_id')->where('business_memberships.business_id',$business)->where('users.email',$data['email'])->first(['business_memberships.status','business_memberships.role']);
            abort_if($member && ($member->status==='active'||$member->role==='owner'),409,'This account already has active access. Use Roles & access to review it.');
            abort_if(StaffInvitation::where('business_id',$business)->where('email',$data['email'])->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at','>',now())->exists(),409,'A pending invitation already exists. Resend or revoke it first.');
            \App\Support\Entitlements::seat($business,$data['email']);
            $invite=StaffInvitation::create(['business_id'=>$business,'invited_by'=>$request->user()->id,'email'=>$data['email'],'role'=>$data['role'],'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addDays(7)]);
            foreach($data['branch_ids'] as $id)DB::table('staff_invitation_branches')->insert(['business_id'=>$business,'invitation_id'=>$invite->id,'branch_id'=>$id]);
            return [$invite->fresh(),$workspace->name];
        },3);
        return response()->json($this->deliver($invite,$name,$token),201);
    }
    public function resend(Request $request,string $business,string $invitation)
    {
        WorkspaceAccess::business($request,$business,'members.manage');$version=(int)$request->validate(['version'=>['required','integer','min:1']])['version'];$token=bin2hex(random_bytes(32));
        [$invite,$name]=DB::transaction(function()use($request,$business,$invitation,$version,$token){
            Business::whereKey($business)->lockForUpdate()->firstOrFail();$workspace=WorkspaceAccess::business($request,$business,'members.manage');
            $invite=StaffInvitation::where('business_id',$business)->whereKey($invitation)->firstOrFail();
            abort_if($invite->version!==$version,409,'Invitation changed. Reload the list.');
            abort_if($invite->accepted_at||$invite->revoked_at,409,'Accepted or revoked invitations cannot be resent.');
            $member=DB::table('business_memberships')->join('users','users.id','=','business_memberships.user_id')->where('business_memberships.business_id',$business)->where('users.email',$invite->email)->first(['business_memberships.status','business_memberships.role']);
            abort_if($member && ($member->status==='active'||$member->role==='owner'),409,'This account already has active access. Review membership instead of resending.');
            StaffInvitations::validateBranches($business,$invite->role,StaffInvitations::branchIds($invite));
            \App\Support\Entitlements::seat($business,$invite->email);
            $invite->forceFill(['token_hash'=>hash('sha256',$token),'expires_at'=>now()->addDays(7),'invited_by'=>$request->user()->id,'delivery_status'=>'pending','version'=>$version+1])->save();return [$invite,$workspace->name];
        },3);
        return response()->json($this->deliver($invite,$name,$token));
    }
    public function revoke(Request $request,string $business,string $invitation)
    {
        WorkspaceAccess::business($request,$business,'members.manage');$version=(int)$request->validate(['version'=>['required','integer','min:1']])['version'];
        return DB::transaction(function()use($request,$business,$invitation,$version){
            Business::whereKey($business)->lockForUpdate()->firstOrFail();WorkspaceAccess::business($request,$business,'members.manage');
            $invite=StaffInvitation::where('business_id',$business)->whereKey($invitation)->firstOrFail();
            abort_if($invite->version!==$version,409,'Invitation changed. Reload the list.');abort_if($invite->accepted_at,409,'This invitation was accepted. Revoke membership under Roles & access instead.');
            if(!$invite->revoked_at)$invite->forceFill(['revoked_at'=>now(),'version'=>$version+1])->save();
            return response()->json(['invitation'=>$this->serialized($invite)]);
        },3);
    }
    private function requestToken(Request $request): string { return $request->validate(['token'=>['required','string','regex:/^[a-f0-9]{64}$/']])['token']; }
    public function preview(Request $request)
    {
        $invite=StaffInvitations::token($this->requestToken($request));$business=Business::findOrFail($invite->business_id);
        $branches=DB::table('branches')->where('business_id',$invite->business_id)->whereIn('id',StaffInvitations::branchIds($invite))->get(['name','status']);
        return response()->json(['business_name'=>$business->name,'email'=>$invite->email,'role'=>$invite->role,'role_label'=>WorkspaceAccess::LABELS[$invite->role],'branches'=>$branches,'expires_at'=>$invite->expires_at,'account_exists'=>User::where('email',$invite->email)->exists()]);
    }
    public function register(Request $request)
    {
        $token=$this->requestToken($request);$data=$request->validate(['name'=>['required','string','max:100'],'password'=>['required','confirmed',Password::min(12)->letters()->numbers()]]);
        $user=DB::transaction(function()use($request,$token,$data){
            $initial=StaffInvitations::token($token);Business::whereKey($initial->business_id)->lockForUpdate()->firstOrFail();$invite=StaffInvitations::token($token,true);
            abort_if(User::where('email',$invite->email)->lockForUpdate()->first()!==null,409,'This email already has an account. Sign in and accept the invitation.');
            StaffInvitations::validateBranches($invite->business_id,$invite->role,StaffInvitations::branchIds($invite));
            $user=User::create(['name'=>$data['name'],'email'=>$invite->email,'password'=>$data['password']]);
            // Possession of the emailed, single-use invitation proves control of this bound email.
            $user->forceFill(['email_verified_at'=>now()])->save();StaffInvitations::attach($invite,$user);
            return $user;
        },3);
        Auth::login($user);$request->session()->regenerate();
        $invite=StaffInvitation::where('token_hash',hash('sha256',$token))->firstOrFail();$request->session()->put('mirror_business_id',$invite->business_id);
        return response()->json(['user'=>StaffInvitations::user($user),'message'=>'Your staff account is ready. You joined the invited business.'],201);
    }
    public function accept(Request $request)
    {
        $token=$this->requestToken($request);
        $business=DB::transaction(function()use($request,$token){
            $initial=StaffInvitations::token($token);Business::whereKey($initial->business_id)->lockForUpdate()->firstOrFail();$invite=StaffInvitations::token($token,true);
            abort_unless(hash_equals($invite->email,Str::lower($request->user()->email)),403,'Sign in with the email address named on this invitation.');
            StaffInvitations::attach($invite,$request->user());
            if(!$request->user()->hasVerifiedEmail())$request->user()->forceFill(['email_verified_at'=>now()])->save();
            return $invite->business_id;
        },3);
        $request->session()->regenerate();$request->session()->put('mirror_business_id',$business);
        return response()->json(['user'=>StaffInvitations::user($request->user()->fresh()),'message'=>'Invitation accepted. You joined the business.']);
    }
}
