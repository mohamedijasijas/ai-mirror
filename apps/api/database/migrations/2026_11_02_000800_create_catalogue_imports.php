<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalogue_imports',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->string('kind',16);$t->string('status',16)->default('preview');$t->char('fingerprint',64);$t->char('file_hash',64);$t->json('plan')->nullable();$t->json('summary');$t->unsignedSmallInteger('row_count');$t->timestamp('expires_at');$t->timestamp('applied_at')->nullable();$t->timestamps();$t->index(['business_id','user_id','created_at'],'import_owner_history');
        });
    }
    public function down(): void {Schema::dropIfExists('catalogue_imports');}
};
