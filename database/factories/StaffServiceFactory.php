<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffService>
 */
class StaffServiceFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = StaffService::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'staff_id' => Staff::factory(),
            'service_id' => Service::factory(),
        ];
    }
}
