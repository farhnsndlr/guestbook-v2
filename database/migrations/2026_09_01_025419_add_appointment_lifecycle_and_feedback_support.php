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
            $table->dateTime('started_at')->nullable()->after('scheduled_at');
            $table->dateTime('completed_at')->nullable()->after('started_at');
            $table->dateTime('feedback_reminder_sent_at')->nullable()->after('staff_reminder_sent_at');
            $table->string('feedback_token', 64)->nullable()->unique()->after('feedback_reminder_sent_at');
        });

        Schema::table('feedback', function (Blueprint $table) {
            $table->uuid('visit_id')->nullable()->change();
            $table->foreignUuid('appointment_id')
                ->nullable()
                ->after('visit_id')
                ->constrained('appointments')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->dropForeign(['appointment_id']);
            $table->dropColumn('appointment_id');
            $table->uuid('visit_id')->nullable(false)->change();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn([
                'started_at',
                'completed_at',
                'feedback_reminder_sent_at',
                'feedback_token',
            ]);
        });
    }
};
