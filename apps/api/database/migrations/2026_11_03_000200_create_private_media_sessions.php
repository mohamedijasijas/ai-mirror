<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('private_media_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id');
            $t->foreign('business_id')->references('id')->on('businesses')->restrictOnDelete();
            $t->uuid('branch_id');
            $t->foreign(['business_id','branch_id'],'private_media_branch_scope')->references(['business_id','id'])->on('branches')->restrictOnDelete();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('request_id');$t->char('request_hash',64);
            $t->string('policy_version',80);$t->string('consent_locale',2);$t->text('consent_text');$t->char('consent_hash',64);
            // DATETIME avoids legacy implicit MySQL automatic TIMESTAMP updates.
            $t->dateTime('consented_at');$t->dateTime('expires_at');
            $t->dateTime('withdrawn_at')->nullable();$t->dateTime('deletion_requested_at')->nullable();
            $t->string('deletion_reason',20)->nullable();$t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('purged_at')->nullable();$t->dateTime('uploaded_at')->nullable();
            $t->string('path')->nullable();$t->string('mime',32)->nullable();
            $t->unsignedInteger('width')->nullable();$t->unsignedInteger('height')->nullable();$t->unsignedInteger('bytes')->nullable();
            $t->unsignedInteger('version')->default(1);$t->timestamps();
            $t->unique(['business_id','request_id'],'private_media_request_once');
            $t->index(['business_id','branch_id','created_at'],'private_media_branch_list');
            $t->index(['expires_at','purged_at'],'private_media_expiry');
        });
    }
    public function down(): void { Schema::dropIfExists('private_media_sessions'); }
};
