<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('catalogue_variants',fn(Blueprint $t)=>$t->unique(['business_id','product_id','id'],'variant_product_image_scope'));
        Schema::create('catalogue_images',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();$t->uuid('product_id');$t->uuid('variant_id')->nullable();
            $t->string('path')->nullable();$t->string('thumbnail_path')->nullable();$t->string('mime',32);$t->unsignedInteger('width');$t->unsignedInteger('height');$t->unsignedInteger('bytes');
            $t->string('purpose',20);$t->string('view_angle',16)->default('front');$t->string('alt_text',200)->nullable();$t->string('review_status',16)->nullable();$t->string('review_note',500)->nullable();$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();$t->unsignedSmallInteger('position')->default(0);$t->unsignedTinyInteger('cover_slot')->nullable();$t->timestamps();$t->softDeletes();
            $t->foreign(['business_id','product_id'],'image_product_tenant')->references(['business_id','id'])->on('catalogue_products')->cascadeOnDelete();
            $t->foreign(['business_id','product_id','variant_id'],'image_variant_tenant')->references(['business_id','product_id','id'])->on('catalogue_variants')->restrictOnDelete();
            $t->unique(['business_id','product_id','cover_slot'],'image_one_cover');$t->index(['business_id','product_id','purpose'],'image_product_purpose');
        });
    }
    public function down(): void { Schema::dropIfExists('catalogue_images');Schema::table('catalogue_variants',fn(Blueprint $t)=>$t->dropUnique('variant_product_image_scope')); }
};
