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
            if (Schema::hasColumn('appointments', 'feedback_reminder_sent_at')) {
                $table->dropColumn('feedback_reminder_sent_at');
            }

            if (! Schema::hasColumn('appointments', 'feedback_email_sent_at')) {
                $table->dateTime('feedback_email_sent_at')->nullable()->after('completed_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'feedback_email_sent_at')) {
                $table->dropColumn('feedback_email_sent_at');
            }

            if (! Schema::hasColumn('appointments', 'feedback_reminder_sent_at')) {
                $table->dateTime('feedback_reminder_sent_at')->nullable()->after('staff_reminder_sent_at');
            }
        });
    }
};
