<?php

namespace Database\Factories;

use App\Models\HistoryClaim;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HistoryClaim> */
class HistoryClaimFactory extends Factory
{
    protected $model = HistoryClaim::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'visit_date' => fake()->date(),
            'service_id' => Service::factory(),
            'queue_reference' => null,
            'status' => 'Pending',
        ];
    }
}
