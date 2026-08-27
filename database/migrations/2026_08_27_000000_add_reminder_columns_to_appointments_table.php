<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('visitor_reminder_sent_at')->nullable()->after('rescheduled_to');
            $table->timestamp('staff_reminder_sent_at')->nullable()->after('visitor_reminder_sent_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['visitor_reminder_sent_at', 'staff_reminder_sent_at']);
        });
    }
};
