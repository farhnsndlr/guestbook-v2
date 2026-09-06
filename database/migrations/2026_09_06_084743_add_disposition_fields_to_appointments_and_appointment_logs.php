<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignUuid('original_staff_id')->nullable()->after('staff_id')->constrained('staff')->nullOnDelete();
        });

        Schema::table('appointment_logs', function (Blueprint $table) {
            $table->foreignUuid('previous_staff_id')->nullable()->after('new_status')->constrained('staff')->nullOnDelete();
            $table->foreignUuid('new_staff_id')->nullable()->after('previous_staff_id')->constrained('staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('new_staff_id');
            $table->dropConstrainedForeignId('previous_staff_id');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_staff_id');
        });
    }
};
