<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Appointment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visitor_id' => Visitor::factory(),
            'staff_id' => Staff::factory(),
            'service_id' => Service::factory(),
            'scheduled_at' => fake()->dateTimeBetween('+1 day', '+30 days'),
            'purpose' => fake()->sentence(),
            'description' => fake()->paragraph(),
            'status' => 'Pending',
        ];
    }

    /**
     * Indicate that the appointment is approved.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'Approved',
        ]);
    }

    /**
     * Indicate that the appointment is rejected.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'Rejected',
            'rejection_reason' => fake()->sentence(),
        ]);
    }
}
