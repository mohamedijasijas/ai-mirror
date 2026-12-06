<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('business_memberships', function (Blueprint $table): void { $table->unsignedInteger('version')->default(1); });
        Schema::create('workspace_access_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->json('before_state')->nullable();
            $table->json('after_state');
            $table->timestamp('created_at');
            $table->index(['business_id', 'id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('workspace_access_events');
        Schema::table('business_memberships', fn (Blueprint $table) => $table->dropColumn('version'));
    }
};
