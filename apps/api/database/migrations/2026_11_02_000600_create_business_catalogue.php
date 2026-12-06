<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalogue_categories',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $t->string('name',120);$t->string('code',32);$t->string('description',500)->nullable();$t->string('status',16)->default('active');$t->unsignedInteger('version')->default(1);$t->timestamps();
            $t->unique(['business_id','id'],'cat_business_id');$t->unique(['business_id','code'],'cat_business_code');
        });
        Schema::create('catalogue_products',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();$t->uuid('category_id');
            $t->string('name',160);$t->text('description')->nullable();$t->string('brand',100)->nullable();$t->string('garment_type',24);$t->string('audience',16);$t->string('status',16)->default('draft');$t->unsignedInteger('version')->default(1);$t->timestamps();
            $t->unique(['business_id','id'],'prod_business_id');$t->foreign(['business_id','category_id'],'prod_category_tenant')->references(['business_id','id'])->on('catalogue_categories')->restrictOnDelete();
            $t->index(['business_id','status'],'prod_business_status');
        });
        Schema::create('catalogue_variants',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();$t->uuid('product_id');
            $t->string('sku',64);$t->string('barcode',64)->nullable();$t->string('size',40)->nullable();$t->string('colour',60)->nullable();$t->decimal('price',12,2);$t->string('status',16)->default('active');$t->timestamps();
            $t->unique(['business_id','sku'],'variant_business_sku');$t->unique(['business_id','barcode'],'variant_business_barcode');
            $t->foreign(['business_id','product_id'],'variant_product_tenant')->references(['business_id','id'])->on('catalogue_products')->cascadeOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('catalogue_variants');Schema::dropIfExists('catalogue_products');Schema::dropIfExists('catalogue_categories'); }
};
