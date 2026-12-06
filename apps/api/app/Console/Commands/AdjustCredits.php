<?php
namespace App\Console\Commands;
use App\Support\CreditWallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
class AdjustCredits extends Command {
 protected $signature='mirror:credits:adjust {business} {operation} {amount} {--expected-version=} {--request-id=} {--reference=} {--reason=} {--operator=}';
 protected $description='Trusted operator: grant/revoke usage credits with a versioned, unique receipt. Does not collect payment.';
 public function handle(): int {try{$d=Validator::make(['business'=>$this->argument('business'),'operation'=>$this->argument('operation'),'amount'=>$this->argument('amount'),'version'=>$this->option('expected-version')],['business'=>['required','uuid'],'operation'=>['required',Rule::in(['grant','revoke'])],'amount'=>['required','integer','min:1','max:'.CreditWallet::MAX_OPERATION],'version'=>['required','integer','min:0']])->validate();$r=CreditWallet::adjust($d['business'],$d['operation'],(int)$d['amount'],(int)$d['version'],(string)$this->option('request-id'),(string)$this->option('reference'),(string)$this->option('operator'),(string)$this->option('reason'));$this->line(json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return self::SUCCESS;}catch(\Throwable $e){$this->error($e->getMessage());return self::FAILURE;}}
}
