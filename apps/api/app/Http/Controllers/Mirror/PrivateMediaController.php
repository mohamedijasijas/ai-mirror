<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\PrivateMediaSession;
use App\Support\{PrivateMedia,WorkspaceAccess,Entitlements,GarmentImage};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PrivateMediaController extends Controller
{
    public function policy(Request $r,string $business)
    {
        WorkspaceAccess::business($r,$business,'media.capture');
        $locale=$r->validate(['locale'=>['required',Rule::in(['en','ta','si'])]])['locale'];
        return response()->json(['policy'=>PrivateMedia::policy($locale)]);
    }

    public function index(Request $r,string $business,string $branch)
    {
        $d=$r->validate(['page'=>['sometimes','integer','min:1'],'status'=>['sometimes',Rule::in(['all','active','unavailable'])]]);
        $q=PrivateMedia::query($r,$business,$branch);
        if(($d['status']??'all')==='active')$q->whereNull('withdrawn_at')->whereNull('deletion_requested_at')->where('expires_at','>',now());
        if(($d['status']??'all')==='unavailable')$q->where(fn($x)=>$x->whereNotNull('withdrawn_at')->orWhereNotNull('deletion_requested_at')->orWhere('expires_at','<=',now()));
        $page=$q->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        return response()->json(['sessions'=>$page->getCollection()->map(fn($s)=>PrivateMedia::payload($s)),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]);
    }

    public function store(Request $r,string $business,string $branch)
    {
        PrivateMedia::branch($r,$business,$branch,true);
        $d=$r->validate(['request_id'=>['required','uuid'],'policy_version'=>['required','string','max:80'],
            'consent_locale'=>['required',Rule::in(['en','ta','si'])],'customer_agreed'=>['required','accepted'],
            'adult_confirmed'=>['required','accepted'],'recorder_confirmed'=>['required','accepted'],
            'recorded_by'=>['prohibited'],'consented_at'=>['prohibited'],'expires_at'=>['prohibited'],'path'=>['prohibited']]);
        $key=Str::lower($d['request_id']);
        $hash=hash('sha256',json_encode([$branch,$r->user()->id,$d['policy_version'],$d['consent_locale']],JSON_THROW_ON_ERROR));
        return DB::transaction(function()use($r,$business,$branch,$d,$key,$hash){
            PrivateMedia::locked($r,$business,$branch);PrivateMedia::branch($r,$business,$branch,true);
            $old=PrivateMediaSession::where('business_id',$business)->where('request_id',$key)->first();
            if($old){abort_unless(hash_equals($old->request_hash,$hash),409,'This private photo request ID was used with different values.');return response()->json(['session'=>PrivateMedia::payload($old,true),'replayed'=>true]);}
            $policy=PrivateMedia::policy($d['consent_locale']);
            abort_unless($policy['version']===$d['policy_version'],409,'Consent notice changed. Review it again.');
            Entitlements::writable($business);
            $limit=config('private-media.active_limit');abort_unless(is_int($limit)&&$limit>0&&$limit<=500,503,'Private photo consent is unavailable.');
            abort_if(PrivateMediaSession::where('business_id',$business)->whereNull('deletion_requested_at')->whereNull('withdrawn_at')->where('expires_at','>',now())->count()>=$limit,422,'This business has reached its active private photo limit.');
            $row=PrivateMediaSession::create(['business_id'=>$business,'branch_id'=>$branch,'recorded_by'=>$r->user()->id,'request_id'=>$key,'request_hash'=>$hash,
                'policy_version'=>$policy['version'],'consent_locale'=>$policy['locale'],'consent_text'=>$policy['text'],'consent_hash'=>hash('sha256',$policy['text']),
                'consented_at'=>now(),'expires_at'=>now()->addHours(24)]);
            return response()->json(['session'=>PrivateMedia::payload($row->fresh(),true),'replayed'=>false],201);
        });
    }

    public function show(Request $r,string $business,string $branch,string $session)
    {
        return response()->json(['session'=>PrivateMedia::payload(PrivateMedia::query($r,$business,$branch)->whereKey($session)->firstOrFail(),true)]);
    }

    public function upload(Request $r,string $business,string $branch,string $session)
    {
        PrivateMedia::branch($r,$business,$branch,true);
        $initial=PrivateMedia::query($r,$business,$branch)->whereKey($session)->firstOrFail();
        abort_unless(PrivateMedia::active($initial),410,'Private photo consent is no longer active.');
        Entitlements::writable($business);
        $d=$r->validate(['version'=>['required','integer','min:1'],'image'=>['required','file','image','mimes:jpg,jpeg,png,webp','extensions:jpg,jpeg,png,webp','max:5120','dimensions:min_width=256,min_height=256,max_width=4096,max_height=4096']]);
        $image=GarmentImage::normalize($r->file('image'));$path=null;
        try {
            return DB::transaction(function()use($r,$business,$branch,$session,$d,$image,&$path){
                $row=PrivateMedia::locked($r,$business,$branch,$session);PrivateMedia::branch($r,$business,$branch,true);
                PrivateMedia::version($row,(int)$d['version']);Entitlements::writable($business);
                abort_unless(PrivateMedia::active($row),410,'Private photo consent is no longer active.');
                abort_if($row->uploaded_at,409,'This consent already has a photo. Delete it and record new consent for another photo.');
                $path=$business.'/'.$row->id.'/'.Str::uuid().'.'.$image['extension'];
                abort_unless(Storage::disk(PrivateMedia::DISK)->put($path,$image['contents']),500,'The image could not be stored. Try again.');
                $row->fill(['path'=>$path,'mime'=>$image['mime'],'width'=>$image['width'],'height'=>$image['height'],'bytes'=>$image['bytes'],'uploaded_at'=>now()]);
                $row->version++;$row->save();
                return response()->json(['session'=>PrivateMedia::payload($row,true)],201);
            });
        } catch(\Throwable $e){
            if($path){try{Storage::disk(PrivateMedia::DISK)->delete($path);}catch(\Throwable $cleanup){report($cleanup);}}
            throw $e;
        }
    }

    public function file(Request $r,string $business,string $branch,string $session)
    {
        // Load bytes under the same business lock as revocation/deletion. No public URLs.
        return DB::transaction(function()use($r,$business,$branch,$session){
            $row=PrivateMedia::locked($r,$business,$branch,$session);
            abort_unless(PrivateMedia::active($row),410,'Private photo consent is no longer active.');
            abort_unless($row->path,404);
            $disk=Storage::disk(PrivateMedia::DISK);abort_unless($disk->exists($row->path),404);
            return response($disk->get($row->path),200,['Content-Type'=>$row->mime,'Content-Disposition'=>'inline; filename="private-photo.'.($row->mime==='image/jpeg'?'jpg':'png').'"',
                'Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff','Cross-Origin-Resource-Policy'=>'same-origin','Referrer-Policy'=>'no-referrer']);
        });
    }

    public function remove(Request $r,string $business,string $branch,string $session)
    {
        PrivateMedia::query($r,$business,$branch)->whereKey($session)->firstOrFail();
        $d=$r->validate(['version'=>['required','integer','min:1'],'action'=>['required',Rule::in(['withdraw','delete'])]]);
        DB::transaction(function()use($r,$business,$branch,$session,$d){
            $row=PrivateMedia::locked($r,$business,$branch,$session);
            // Exact repeat remains safe without bypassing access checks or reviving consent.
            if($row->deletion_requested_at&&($d['action']==='delete'||$row->withdrawn_at))return;
            PrivateMedia::version($row,(int)$d['version']);
            if($d['action']==='withdraw')$row->withdrawn_at=now();
            $row->deletion_requested_at??=now();$row->deletion_reason=$d['action'];$row->deleted_by=$r->user()->id;
            $row->version++;$row->save();
        });
        PrivateMedia::purge($business,$session);
        return $this->show($r,$business,$branch,$session);
    }
}
