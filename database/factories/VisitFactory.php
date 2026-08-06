<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    protected $model = Visit::class;

    public function definition(): array
    {
        return [
            'visitor_id' => Visitor::factory(),
            'appointment_id' => null,
            'staff_id' => Staff::factory(),
            'service_id' => Service::factory(),
            'visit_source' => 'Walk-in',
            'visit_status' => 'Created',
            'institution_name' => fake()->company(),
            'visitor_position' => fake()->jobTitle(),
            'notes' => fake()->sentence(),
            'arrived_at' => now(),
        ];
    }

    public function walkIn(): static
    {
        return $this->state(fn () => ['visit_source' => 'Walk-in', 'appointment_id' => null]);
    }

    public function appointment(): static
    {
        return $this->state(fn () => ['visit_source' => 'Appointment']);
    }

    public function checkedIn(): static
    {
        return $this->state(fn () => ['visit_status' => 'Checked-in']);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'visit_status' => 'Completed',
            'completed_at' => now(),
        ]);
    }
}
