<?php

namespace Database\Seeders;

use App\Models\Feedback;
use App\Models\Visit;
use Illuminate\Database\Seeder;

class FeedbackSeeder extends Seeder
{
    public function run(): void
    {
        $visit = Visit::first();
        if (! $visit) {
            return;
        }

        // Ensure visit is Completed for feedback seeding
        if ($visit->visit_status !== 'Completed') {
            $visit->update(['visit_status' => 'Completed', 'completed_at' => now()]);
        }

        Feedback::firstOrCreate(
            ['visit_id' => $visit->id],
            [
                'rating' => 4,
                'comment' => '[DEV] Pelayanan sangat baik dan profesional.',
                'submitted_at' => now(),
            ],
        );
    }
}
