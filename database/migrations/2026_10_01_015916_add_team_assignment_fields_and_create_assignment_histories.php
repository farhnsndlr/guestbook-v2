<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['visits', 'appointments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignUuid('team_id')->nullable()->after('service_id')->constrained('teams')->nullOnDelete();
                $table->foreignId('assigned_by')->nullable()->after('team_id')->constrained('users')->nullOnDelete();
                $table->timestamp('assigned_at')->nullable()->after('assigned_by');
                $table->index(['team_id', 'staff_id']);
                $table->index('assigned_at');
                $table->index('staff_id');
                $table->index('assigned_by');
            });
        }

        Schema::create('assignment_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuidMorphs('assignable');
            $table->foreignUuid('previous_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignUuid('new_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignUuid('previous_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignUuid('new_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('action', 20);
            $table->string('reason', 500)->nullable();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['assignable_type', 'assignable_id', 'created_at'], 'assignment_history_meeting_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_histories');

        foreach (['visits', 'appointments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['staff_id']);
                $table->dropForeign(['assigned_by']);
                $table->dropForeign(['team_id']);
            });
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex(['staff_id']);
                $table->dropIndex(['assigned_by']);
                $table->dropIndex(['assigned_at']);
                $table->dropIndex(['team_id', 'staff_id']);
                $table->dropColumn(['assigned_by', 'team_id', 'assigned_at']);
            });
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            });
        }
    }
};
