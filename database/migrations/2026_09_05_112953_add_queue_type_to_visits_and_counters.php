<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('queue_type', 20)->nullable()->after('queue_date');
            $table->dropUnique(['queue_date', 'queue_number']);
            $table->unique(['queue_date', 'queue_type', 'queue_number']);
        });

        Schema::table('visit_queue_counters', function (Blueprint $table) {
            $table->string('queue_type', 20)->default('walk_in')->after('queue_date');
            $table->dropPrimary(['queue_date']);
            $table->primary(['queue_date', 'queue_type']);
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropUnique(['queue_date', 'queue_type', 'queue_number']);
            $table->dropColumn('queue_type');
            $table->unique(['queue_date', 'queue_number']);
        });

        Schema::table('visit_queue_counters', function (Blueprint $table) {
            $table->dropPrimary(['queue_date', 'queue_type']);
            $table->dropColumn('queue_type');
            $table->primary('queue_date');
        });
    }
};
