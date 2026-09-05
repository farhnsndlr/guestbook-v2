<?php

namespace Database\Factories;

use App\Enums\StaffAttendanceStatus;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StaffAttendance> */
class StaffAttendanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'staff_id' => Staff::factory(),
            'attendance_date' => fake()->date(),
            'status' => fake()->randomElement(StaffAttendanceStatus::cases()),
            'recorded_by' => User::factory(),
            'recorded_at' => now(),
            'updated_by' => null,
        ];
    }
}
