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
        Schema::table('visit_queue_counters', function (Blueprint $table) {
            $table->string('team_code', 50)->default('GLOBAL');
            $table->dropPrimary(['queue_date', 'queue_type']);
            $table->primary(['queue_date', 'queue_type', 'team_code']);
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropUnique(['queue_date', 'queue_type', 'queue_number']);
            $table->string('ticket_number', 50)->nullable()->after('queue_number');
            $table->unique(['queue_date', 'ticket_number']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->string('ticket_number', 50)->nullable()->after('status')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['ticket_number']);
            $table->dropColumn('ticket_number');
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropUnique(['queue_date', 'ticket_number']);
            $table->dropColumn('ticket_number');
            $table->unique(['queue_date', 'queue_type', 'queue_number']);
        });

        Schema::table('visit_queue_counters', function (Blueprint $table) {
            $table->dropPrimary(['queue_date', 'queue_type', 'team_code']);
            $table->dropColumn('team_code');
            $table->primary(['queue_date', 'queue_type']);
        });
    }
};
