<?php
namespace App\Console\Commands;
use App\Models\PrivateMediaSession;
use App\Support\PrivateMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
class PurgePrivateMedia extends Command
{
    protected $signature='mirror:purge-private-media {--limit=500} {--orphans : Remove unreferenced normalized files older than 24 hours}';
    protected $description='Delete expired/withdrawn private photo bytes and retry failed cleanup. Keeps consent audit metadata.';
    public function handle(): int
    {
        $limit=filter_var($this->option('limit'),FILTER_VALIDATE_INT);
        if($limit===false||$limit<1||$limit>5000){$this->error('Limit must be between 1 and 5000.');return self::FAILURE;}
        $ok=0;$failed=0;
        $rows=PrivateMediaSession::whereNull('purged_at')->where(fn($q)=>$q->where('expires_at','<=',now())->orWhereNotNull('withdrawn_at')->orWhereNotNull('deletion_requested_at'))->orderBy('expires_at')->limit($limit)->get(['id','business_id']);
        foreach($rows as $row){try{PrivateMedia::purge($row->business_id,$row->id)?$ok++:$failed++;}catch(\Throwable $e){report($e);$failed++;}}
        if($this->option('orphans')){
            try{
                $disk=Storage::disk(PrivateMedia::DISK);
                foreach($disk->allFiles() as $path){
                    if(!preg_match('~^[a-f0-9-]{36}/[a-f0-9-]{36}/[a-f0-9-]{36}\.(jpg|png)$~',$path))continue;
                    if($disk->lastModified($path)>now()->subDay()->timestamp||PrivateMediaSession::where('path',$path)->exists())continue;
                    $disk->delete($path)?$ok++:$failed++;
                }
            }catch(\Throwable $e){report($e);$failed++;}
        }
        $this->line(json_encode(['purged'=>$ok,'failed'=>$failed]));
        return $failed?self::FAILURE:self::SUCCESS;
    }
}
