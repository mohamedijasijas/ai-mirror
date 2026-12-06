<?php
namespace App\Console\Commands;
use App\Models\CreditReservation;
use App\Support\CreditWallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
class SimulateCredits extends Command {
 protected $signature='mirror:credits:simulate {business} {action} {--amount=1} {--key=} {--reservation=} {--operator=} {--reason=}';
 protected $description='LOCAL/TESTING ONLY: simulate a credit lifecycle without calling an AI provider.';
 public function handle(): int {try{
  if(!in_array(config('app.env'),['local','testing'],true))throw new \RuntimeException('Credit simulation is allowed only in local/testing environments.');
  $d=Validator::make(['business'=>$this->argument('business'),'action'=>$this->argument('action'),'amount'=>$this->option('amount'),'key'=>$this->option('key'),'reservation'=>$this->option('reservation')],['business'=>['required','uuid'],'action'=>['required',Rule::in(['reserve','start','capture','release','refund'])],'amount'=>['required','integer','min:1','max:'.CreditWallet::MAX_OPERATION],'key'=>['required_if:action,reserve','nullable','uuid'],'reservation'=>['required_unless:action,reserve','nullable','uuid']])->validate();
  if($d['action']==='reserve')$r=CreditWallet::reserve($d['business'],$d['key'],(int)$d['amount'],'local_test',(string)$this->option('operator'),(string)$this->option('reason'));
  else{CreditReservation::where('business_id',$d['business'])->whereKey($d['reservation'])->where('purpose','local_test')->firstOrFail();$r=CreditWallet::settle($d['business'],$d['reservation'],$d['action'],(string)$this->option('operator'),(string)$this->option('reason'));}
  $this->line(json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return self::SUCCESS;
 }catch(\Throwable $e){$this->error($e->getMessage());return self::FAILURE;}}
}
