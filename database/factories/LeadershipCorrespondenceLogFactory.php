<?php

namespace Database\Factories;

use App\Models\LeadershipCorrespondence;
use App\Models\LeadershipCorrespondenceLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LeadershipCorrespondenceLog> */
class LeadershipCorrespondenceLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'leadership_correspondence_id' => LeadershipCorrespondence::factory(),
            'event' => 'submitted',
            'from_status' => null,
            'to_status' => LeadershipCorrespondenceStatus::Submitted->value,
            'actor_id' => null,
        ];
    }
}
