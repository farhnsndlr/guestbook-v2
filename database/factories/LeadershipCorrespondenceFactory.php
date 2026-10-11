<?php

namespace Database\Factories;

use App\Enums\LeadershipCorrespondenceStatus;
use App\Models\LeadershipCorrespondence;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LeadershipCorrespondence> */
class LeadershipCorrespondenceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'appointment_id' => null,
            'status' => LeadershipCorrespondenceStatus::Submitted,
            'submitted_at' => now(),
        ];
    }
}
