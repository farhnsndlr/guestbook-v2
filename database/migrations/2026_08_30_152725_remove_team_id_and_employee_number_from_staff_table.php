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
        Schema::table('staff', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropUnique(['employee_number']);
            $table->dropColumn(['team_id', 'employee_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->foreignUuid('team_id')
                ->nullable()
                ->constrained('teams')
                ->cascadeOnDelete();
            $table->string('employee_number')->nullable()->unique();
        });
    }
};
