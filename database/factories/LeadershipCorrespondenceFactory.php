<?php

namespace Database\Factories;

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
            'status' => 'submitted',
            'submitted_at' => now(),
        ];
    }
}
