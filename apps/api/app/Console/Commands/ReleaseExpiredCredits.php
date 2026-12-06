<?php
namespace App\Console\Commands;
use App\Models\CreditReservation;
use App\Support\CreditWallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
class ReleaseExpiredCredits extends Command {
 protected $signature='mirror:credits:release-expired {--business=} {--limit=500}';protected $description='Release expired undispatched holds only. Processing holds require an explicit confirmed outcome.';
 public function handle(): int {try{$d=Validator::make(['business'=>$this->option('business'),'limit'=>$this->option('limit')],['business'=>['nullable','uuid'],'limit'=>['required','integer','min:1','max:5000']])->validate();$q=CreditReservation::where('status','reserved')->where('expires_at','<=',now());if(!empty($d['business']))$q->where('business_id',$d['business']);$rows=$q->orderBy('expires_at')->orderBy('id')->limit((int)$d['limit'])->get();$released=0;$failed=0;foreach($rows as $h){try{$r=CreditWallet::settle($h->business_id,$h->id,'expire','system:expiry','Undispatched reservation expired');if(!$r['replayed'])$released++;}catch(\Throwable $e){$current=CreditReservation::find($h->id);if($current&&$current->status==='reserved'){$failed++;$this->error('Could not release reservation '.$h->id.': '.$e->getMessage());}}}$this->line(json_encode(['released'=>$released,'failed'=>$failed,'limit'=>(int)$d['limit']]));return $failed?self::FAILURE:self::SUCCESS;}catch(\Throwable $e){$this->error($e->getMessage());return self::FAILURE;}}
}
