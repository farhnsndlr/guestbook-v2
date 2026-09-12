<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['visits', 'appointments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->text('meeting_result')->nullable();
                $table->text('follow_up')->nullable();
                $table->string('follow_up_status')->nullable();
                $table->timestamp('result_recorded_at')->nullable();
                $table->foreignId('result_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['visits', 'appointments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('result_recorded_by');
                $table->dropColumn(['meeting_result', 'follow_up', 'follow_up_status', 'result_recorded_at']);
            });
        }
    }
};
