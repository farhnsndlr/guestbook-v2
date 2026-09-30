<?php

namespace Database\Factories;

use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TeamMembership> */
class TeamMembershipFactory extends Factory
{
    protected $model = TeamMembership::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'staff_id' => Staff::factory(),
            'is_active' => true,
            'is_leader' => false,
            'joined_at' => now(),
            'left_at' => null,
        ];
    }

    public function leader(): static
    {
        return $this->state(fn (): array => ['is_leader' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false, 'is_leader' => false, 'left_at' => now()]);
    }
}
