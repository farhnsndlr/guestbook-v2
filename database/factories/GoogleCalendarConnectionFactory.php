<?php

namespace Database\Factories;

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GoogleCalendarConnection> */
class GoogleCalendarConnectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'singleton_key' => 1,
            'generation' => 1,
            'connected_by' => User::factory(),
            'google_subject' => fake()->uuid(),
            'google_email' => fake()->safeEmail(),
            'calendar_id' => 'calendar@example.com',
            'status' => 'connected',
            'access_token' => fake()->sha256(),
            'refresh_token' => fake()->sha256(),
            'token_expires_at' => now()->addHour(),
            'scopes' => ['https://www.googleapis.com/auth/calendar.events.owned'],
            'connected_at' => now(),
        ];
    }
}
