<?php

use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('demo seeder creates valid idempotent business data', function () {
    $this->seed(DemoDataSeeder::class);

    $counts = [
        User::where('email', 'like', '%@guestbook.test')->orWhere('email', 'like', '%@example.test')->count(),
        Staff::where('email', 'like', 'demo.%@guestbook.test')->count(),
        Visitor::where('email', 'like', 'demo.%@example.test')->count(),
        Service::where('code', 'like', 'DEMO-SVC-%')->count(),
        Appointment::where('purpose', 'like', 'DEMO %')->count(),
        Visit::where('notes', 'like', 'DEMO %')->count(),
        Feedback::where('comment', 'like', 'DEMO %')->count(),
        StaffAttendance::whereHas('staff', fn ($query) => $query->where('email', 'like', 'demo.%@guestbook.test'))->count(),
    ];

    expect($counts[1])->toBe(42)
        ->and($counts[2])->toBe(200)
        ->and($counts[3])->toBe(11)
        ->and($counts[4])->toBe(360)
        ->and($counts[5])->toBe(420)
        ->and($counts[6])->toBeGreaterThan(0)
        ->and($counts[7])->toBeGreaterThan(2000)
        ->and(Service::where('code', 'like', 'DEMO-SVC-%')->where('is_active', true)->whereDoesntHave('staff')->count())->toBe(0)
        ->and(Appointment::whereHas('staff', fn ($query) => $query->where('is_active', false))->count())->toBe(0)
        ->and(Visit::whereHas('staff', fn ($query) => $query->where('is_active', false))->count())->toBe(0);

    $this->seed(DemoDataSeeder::class);

    expect([
        User::where('email', 'like', '%@guestbook.test')->orWhere('email', 'like', '%@example.test')->count(),
        Staff::where('email', 'like', 'demo.%@guestbook.test')->count(),
        Visitor::where('email', 'like', 'demo.%@example.test')->count(),
        Service::where('code', 'like', 'DEMO-SVC-%')->count(),
        Appointment::where('purpose', 'like', 'DEMO %')->count(),
        Visit::where('notes', 'like', 'DEMO %')->count(),
        Feedback::where('comment', 'like', 'DEMO %')->count(),
        StaffAttendance::whereHas('staff', fn ($query) => $query->where('email', 'like', 'demo.%@guestbook.test'))->count(),
    ])->toBe($counts);
});
