<?php

namespace Database\Factories;

use App\Models\ServiceHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceHour>
 */
class ServiceHourFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'day_of_week' => fake()->unique()->numberBetween(1, 7),
            'day_name' => 'Senin',
            'is_active' => true,
            'open_time' => '08:00',
            'close_time' => '16:00',
            'notes' => 'Layanan reguler',
        ];
    }
}
