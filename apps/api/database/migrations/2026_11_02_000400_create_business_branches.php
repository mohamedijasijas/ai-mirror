<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120); $table->string('code', 24);
            $table->string('address', 500); $table->string('phone', 32)->nullable(); $table->string('email', 254)->nullable();
            $table->string('timezone', 64); $table->json('opening_hours');
            $table->string('status', 16)->default('active'); $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['business_id', 'code'], 'branches_business_code_unique');
            $table->unique(['business_id', 'id'], 'branches_business_id_unique');
        });
        Schema::create('branch_memberships', function (Blueprint $table): void {
            $table->id(); $table->uuid('business_id'); $table->uuid('branch_id'); $table->unsignedBigInteger('user_id'); $table->timestamps();
            $table->foreign(['business_id','branch_id'], 'branch_memberships_branch_fk')->references(['business_id','id'])->on('branches')->cascadeOnDelete();
            $table->foreign(['business_id','user_id'], 'branch_memberships_workspace_fk')->references(['business_id','user_id'])->on('business_memberships')->cascadeOnDelete();
            $table->unique(['branch_id','user_id'], 'branch_memberships_unique');
            $table->index(['business_id','user_id'], 'branch_memberships_user_index');
        });
    }
    public function down(): void { Schema::dropIfExists('branch_memberships'); Schema::dropIfExists('branches'); }
};
