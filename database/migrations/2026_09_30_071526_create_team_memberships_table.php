<?php

use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_leader')->default(false);
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'staff_id']);
            $table->index(['team_id', 'is_active']);
            $table->index(['staff_id', 'is_active']);
            $table->index(['team_id', 'is_leader']);
        });

        $report = ['migrated' => 0, 'missing_staff' => 0, 'null' => 0, 'conflicts' => 0];

        Team::withTrashed()->each(function (Team $team) use (&$report): void {
            if ($team->leader_staff_id === null) {
                $report['null']++;

                return;
            }

            $staff = Staff::withTrashed()->where('user_id', $team->leader_staff_id)->first();
            if ($staff === null) {
                $report['missing_staff']++;
                Log::warning('Ketua Tim legacy tidak memiliki Staff terkait.', ['team_id' => $team->id]);

                return;
            }

            $existingLeader = TeamMembership::query()->where('team_id', $team->id)->where('is_active', true)->where('is_leader', true)->first();
            if ($existingLeader !== null && $existingLeader->staff_id !== $staff->id) {
                $report['conflicts']++;

                return;
            }

            TeamMembership::query()->updateOrCreate(
                ['team_id' => $team->id, 'staff_id' => $staff->id],
                ['is_active' => true, 'is_leader' => true, 'joined_at' => now(), 'left_at' => null],
            );
            $report['migrated']++;
        });

        Log::info('Backfill ketua Tim legacy selesai.', $report);
    }

    public function down(): void
    {
        Schema::dropIfExists('team_memberships');
    }
};
