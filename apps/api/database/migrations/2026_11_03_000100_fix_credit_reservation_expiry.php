<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) return;

        // Legacy MySQL/MariaDB can implicitly give the first non-null TIMESTAMP
        // DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP. A deadline must
        // never follow the row's update time. Preserve existing displayed values.
        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->dateTime('expires_at')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) return;

        Schema::table('credit_reservations', function (Blueprint $table) {
            // Explicit NULL prevents legacy implicit automatic-update behavior.
            $table->timestamp('expires_at')->nullable()->default(null)->change();
        });
    }
};
