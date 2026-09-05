<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->date('queue_date')->nullable()->after('visit_status')->index();
            $table->unsignedInteger('queue_number')->nullable()->after('queue_date');
            $table->unique(['queue_date', 'queue_number']);
        });

        Schema::create('visit_queue_counters', function (Blueprint $table) {
            $table->date('queue_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_queue_counters');

        Schema::table('visits', function (Blueprint $table) {
            $table->dropUnique(['queue_date', 'queue_number']);
            $table->dropIndex(['queue_date']);
            $table->dropColumn(['queue_date', 'queue_number']);
        });
    }
};
