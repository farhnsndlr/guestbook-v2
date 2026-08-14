<?php

namespace Database\Factories;

use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visitor>
 */
class VisitorFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Visitor::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $idType = fake()->randomElement(['NIK', 'NUPTK']);

        return [
            'user_id' => null,
            'name' => fake()->name(),
            'gender' => fake()->randomElement(['L', 'P']),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->address(),
            'institution_name' => fake()->company(),
            'identification_type' => $idType,
            'identification_number' => fake()->unique()->numerify('################'),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the visitor is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the visitor has no identification.
     */
    public function withoutIdentification(): static
    {
        return $this->state(fn (array $attributes) => [
            'identification_type' => null,
            'identification_number' => null,
        ]);
    }
}
