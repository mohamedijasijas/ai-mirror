<?php
namespace App\Support;
use App\Models\{Business,Branch,PrivateMediaSession};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};

final class PrivateMedia
{
    public const DISK = 'mirror_private_media';

    public static function policy(string $locale): array
    {
        $texts = config('private-media.notices');
        abort_unless(is_array($texts) && isset($texts[$locale]) && is_string($texts[$locale]),503,'Private photo consent is unavailable.');
        // The notice explicitly promises 24 hours; fail closed if config drifts.
        abort_unless(config('private-media.retention_hours') === 24,503,'Private photo consent is unavailable.');
        return ['version'=>config('private-media.policy_version'),'locale'=>$locale,'text'=>$texts[$locale],'retention_hours'=>24];
    }

    public static function branch(Request $r,string $business,string $branch,bool $write=false): Branch
    {
        WorkspaceAccess::business($r,$business,'media.capture');
        $b = BranchAccess::branch($r,$business,$branch);
        if ($write) abort_unless($b->status==='active',409,'Private photos require an active branch.');
        return $b;
    }

    public static function query(Request $r,string $business,string $branch)
    {
        self::branch($r,$business,$branch);
        $q=PrivateMediaSession::where('business_id',$business)->where('branch_id',$branch);
        $w=WorkspaceAccess::business($r,$business);
        if (!in_array('media.manage',WorkspaceAccess::permissions($w->pivot->role),true)) $q->where('recorded_by',$r->user()->id);
        return $q;
    }

    public static function locked(Request $r,string $business,string $branch,?string $id=null): ?PrivateMediaSession
    {
        Business::whereKey($business)->lockForUpdate()->firstOrFail();
        self::branch($r,$business,$branch);
        return $id ? self::query($r,$business,$branch)->whereKey($id)->lockForUpdate()->firstOrFail() : null;
    }

    public static function active(PrivateMediaSession $row): bool
    {
        return !$row->withdrawn_at && !$row->deletion_requested_at && $row->expires_at->gt(now());
    }

    public static function version(PrivateMediaSession $row,int $version): void
    {
        abort_unless($row->version===$version,409,'Private photo record changed. Reload before continuing.');
    }

    public static function payload(PrivateMediaSession $row,bool $detail=false): array
    {
        $active=self::active($row);
        $status=$row->withdrawn_at?'withdrawn':($row->deletion_requested_at?'deleted':($row->expires_at->lte(now())?'expired':'active'));
        $data=['id'=>$row->id,'branch_id'=>$row->branch_id,'version'=>$row->version,'status'=>$status,'consented_at'=>$row->consented_at,
            'expires_at'=>$row->expires_at,'withdrawn_at'=>$row->withdrawn_at,'deletion_requested_at'=>$row->deletion_requested_at,
            'purged_at'=>$row->purged_at,'has_photo'=>(bool)$row->uploaded_at,'width'=>$row->width,'height'=>$row->height,'bytes'=>$row->bytes,
            'photo_url'=>$active&&$row->path?'/api/v1/businesses/'.$row->business_id.'/branches/'.$row->branch_id.'/private-media/'.$row->id.'/file':null,
            'cleanup_pending'=>!$active && (bool)$row->path,'consent_locale'=>$row->consent_locale,'policy_version'=>$row->policy_version];
        if($detail)$data+=['consent_text'=>$row->consent_text,'recorded_by'=>$row->recorded_by,'consent_method'=>'staff_attestation'];
        return $data;
    }

    /** Block access before removing bytes; deletion failures retain the path for retry. */
    public static function purge(string $business,string $id): bool
    {
        return DB::transaction(function()use($business,$id){
            Business::whereKey($business)->lockForUpdate()->firstOrFail();
            $row=PrivateMediaSession::where('business_id',$business)->whereKey($id)->lockForUpdate()->firstOrFail();
            if(self::active($row))return true;
            if($row->path){
                try {
                    $disk=Storage::disk(self::DISK);
                    if($disk->exists($row->path)&&!$disk->delete($row->path))return false;
                } catch(\Throwable $e){report($e);return false;}
            }
            if(!$row->purged_at){$row->path=null;$row->purged_at=now();$row->version++;$row->save();}
            return true;
        });
    }
}
