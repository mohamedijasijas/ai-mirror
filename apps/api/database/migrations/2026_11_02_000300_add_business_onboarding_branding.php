<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->char('country_code', 2)->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('website_url', 500)->nullable();
            $table->char('brand_primary', 7)->default('#214B3A');
            $table->char('brand_accent', 7)->default('#C9D6B7');
            $table->string('preferred_language', 2)->default('en');
            $table->string('logo_path')->nullable();
            $table->string('logo_mime', 32)->nullable();
            $table->unsignedInteger('branding_version')->default(1);
            $table->timestamp('branding_reviewed_at')->nullable();
            $table->timestamp('setup_confirmed_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn(['country_code','contact_email','contact_phone','address','website_url','brand_primary','brand_accent','preferred_language','logo_path','logo_mime','branding_version','branding_reviewed_at','setup_confirmed_at']));
    }
};
