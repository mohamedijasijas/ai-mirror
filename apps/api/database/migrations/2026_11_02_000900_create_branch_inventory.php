<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('branch_inventory',function(Blueprint $t){
   $t->uuid('id')->primary();$t->uuid('business_id');$t->uuid('branch_id');$t->uuid('product_id');$t->uuid('variant_id');$t->unsignedInteger('quantity')->default(0);$t->unsignedInteger('low_stock_threshold')->default(0);$t->unsignedInteger('version')->default(1);$t->timestamps();
   $t->foreign(['business_id','branch_id'],'stock_branch_scope')->references(['business_id','id'])->on('branches')->restrictOnDelete();
   $t->foreign(['business_id','product_id','variant_id'],'stock_variant_scope')->references(['business_id','product_id','id'])->on('catalogue_variants')->restrictOnDelete();
   $t->unique(['branch_id','variant_id'],'stock_branch_variant');$t->index(['business_id','branch_id'],'stock_business_branch');
  });
  Schema::create('inventory_events',function(Blueprint $t){
   $t->uuid('id')->primary();$t->uuid('business_id');$t->uuid('branch_id');$t->uuid('product_id');$t->uuid('variant_id');$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->uuid('request_id');$t->char('request_hash',64);$t->string('operation',16);$t->string('reason',500);$t->string('sku',64);$t->string('product_name',160);$t->unsignedInteger('before_quantity')->nullable();$t->unsignedInteger('after_quantity');$t->unsignedInteger('before_threshold')->nullable();$t->unsignedInteger('after_threshold');$t->integer('delta');$t->unsignedInteger('stock_version');$t->timestamp('created_at');
   $t->foreign(['business_id','branch_id'],'stock_event_branch_scope')->references(['business_id','id'])->on('branches')->restrictOnDelete();
   $t->foreign(['business_id','product_id','variant_id'],'stock_event_variant_scope')->references(['business_id','product_id','id'])->on('catalogue_variants')->restrictOnDelete();
   $t->unique(['business_id','actor_id','request_id'],'stock_request_once');$t->index(['business_id','branch_id','created_at'],'stock_event_history');
  });
 }
 public function down(): void {Schema::dropIfExists('inventory_events');Schema::dropIfExists('branch_inventory');}
};
