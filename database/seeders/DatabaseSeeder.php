<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database based on environment.
     *
     * Production: Runs only ProductionSeeder (zero dummy data, zero role resets).
     * Non-production (local, testing, staging): Runs DevelopmentSeeder.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->call(ProductionSeeder::class);

            return;
        }

        $this->call(DevelopmentSeeder::class);
    }
}
