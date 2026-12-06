<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up(): void {
  Schema::create('business_plans',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();$t->string('plan_code',32);$t->string('status',16);$t->timestamp('starts_at');$t->timestamp('ends_at')->nullable();$t->unsignedInteger('version')->default(1);$t->string('source',24);$t->timestamps();$t->unique('business_id');});
  Schema::create('business_plan_events',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();$t->string('operator',100);$t->string('reason',500);$t->json('before_state')->nullable();$t->json('after_state');$t->timestamp('created_at');$t->index(['business_id','created_at'],'plan_business_history');});
  // Existing data is preserved. Development access fails closed outside local/testing.
  DB::table('businesses')->orderBy('id')->chunk(100,function($rows){foreach($rows as $row){$state=['plan_code'=>'development','status'=>'active','starts_at'=>now()->toIso8601String(),'ends_at'=>null,'version'=>1,'source'=>'migration'];DB::table('business_plans')->insert(['id'=>(string)\Illuminate\Support\Str::uuid(),'business_id'=>$row->id,'plan_code'=>'development','status'=>'active','starts_at'=>now(),'ends_at'=>null,'version'=>1,'source'=>'migration','created_at'=>now(),'updated_at'=>now()]);DB::table('business_plan_events')->insert(['id'=>(string)\Illuminate\Support\Str::uuid(),'business_id'=>$row->id,'operator'=>'system:migration','reason'=>'Existing development workspace preserved','before_state'=>null,'after_state'=>json_encode($state),'created_at'=>now()]);}});
 }
 public function down(): void {Schema::dropIfExists('business_plan_events');Schema::dropIfExists('business_plans');}
};
