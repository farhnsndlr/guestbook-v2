<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TeamAttendance> */
class TeamAttendanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'attendance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => 'present',
            'recorded_by' => User::factory(),
            'recorded_at' => now(),
        ];
    }
}
