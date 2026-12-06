<?php
namespace App\Console\Commands;
use App\Models\{Business,BusinessPlan,BusinessPlanEvent};
use App\Support\Entitlements;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;
class AssignBusinessPlan extends Command {
 protected $signature='mirror:plans:assign {business} {plan} {--status=active} {--days=30} {--expected-version=} {--reason=} {--operator=}';
 protected $description='Trusted operator only: assign a versioned plan period and record an audit event. Does not bill or grant credits.';
 public function handle(): int {
  try {
   $d=Validator::make(['business'=>$this->argument('business'),'plan'=>$this->argument('plan'),'status'=>$this->option('status'),'days'=>$this->option('days'),'version'=>$this->option('expected-version'),'reason'=>trim((string)$this->option('reason')),'operator'=>trim((string)$this->option('operator'))],['business'=>['required','uuid'],'plan'=>['required',Rule::in(['development','starter','growth','scale'])],'status'=>['required',Rule::in(['active','trialing','paused','cancelled'])],'days'=>['required','integer','min:0','max:3660'],'version'=>['required','integer','min:1'],'reason'=>['required','string','min:3','max:500','not_regex:/[\x00-\x1F\x7F]/'],'operator'=>['required','string','min:2','max:100','not_regex:/[\x00-\x1F\x7F]/']])->validate();
   if(!Entitlements::definition($d['plan']))throw new \RuntimeException('Plan configuration is invalid.');
   if($d['plan']==='development'&&!in_array(config('app.env'),['local','testing'],true))throw new \RuntimeException('Development access is not allowed in this environment.');
   if(($d['plan']!=='development'||$d['status']==='trialing')&&(int)$d['days']<1)throw new \RuntimeException('Non-development plans and trials require a finite period.');
   $p=DB::transaction(function()use($d){Business::whereKey($d['business'])->lockForUpdate()->firstOrFail();$p=BusinessPlan::where('business_id',$d['business'])->lockForUpdate()->firstOrFail();if($p->version!==(int)$d['version'])throw new \RuntimeException('Plan changed. Read the current version before assigning.');$before=Entitlements::state($p);$p->fill(['plan_code'=>$d['plan'],'status'=>$d['status'],'starts_at'=>now(),'ends_at'=>(int)$d['days']>0?now()->addDays((int)$d['days']):null,'version'=>$p->version+1,'source'=>'operator'])->save();BusinessPlanEvent::create(['business_id'=>$d['business'],'operator'=>$d['operator'],'reason'=>$d['reason'],'before_state'=>$before,'after_state'=>Entitlements::state($p),'created_at'=>now()]);return $p;},3);
   $this->line(json_encode(Entitlements::state($p),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return self::SUCCESS;
  }catch(\Throwable $e){$this->error($e->getMessage());return self::FAILURE;}
 }
}
