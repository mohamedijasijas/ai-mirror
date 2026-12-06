<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('staff_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary(); $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email',254); $table->string('role',32); $table->char('token_hash',64)->unique();
            $table->timestamp('expires_at'); $table->timestamp('accepted_at')->nullable(); $table->timestamp('revoked_at')->nullable();
            $table->string('delivery_status',16)->default('pending'); $table->unsignedInteger('version')->default(1); $table->timestamps();
            $table->index(['business_id','email']); $table->unique(['business_id','id'],'staff_invitations_business_id_unique');
        });
        Schema::create('staff_invitation_branches', function (Blueprint $table): void {
            $table->id(); $table->uuid('business_id'); $table->uuid('invitation_id'); $table->uuid('branch_id');
            $table->foreign(['business_id','invitation_id'],'invite_branches_invitation_fk')->references(['business_id','id'])->on('staff_invitations')->cascadeOnDelete();
            $table->foreign(['business_id','branch_id'],'invite_branches_branch_fk')->references(['business_id','id'])->on('branches')->cascadeOnDelete();
            $table->unique(['invitation_id','branch_id'],'invite_branches_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('staff_invitation_branches'); Schema::dropIfExists('staff_invitations'); }
};
