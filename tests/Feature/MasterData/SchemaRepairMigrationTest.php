<?php

use Illuminate\Support\Facades\Schema;

test('repair migration ensures workflow_type and default_duration_minutes exist on services', function () {
    expect(Schema::hasColumn('services', 'workflow_type'))->toBeTrue()
        ->and(Schema::hasColumn('services', 'default_duration_minutes'))->toBeTrue();
});

test('repair migration ensures calendar columns exist on appointments', function () {
    $calendarColumns = [
        'calendar_duration_minutes',
        'calendar_ends_at',
        'calendar_location',
        'calendar_attendee_email',
        'calendar_snapshotted_at',
    ];

    foreach ($calendarColumns as $column) {
        expect(Schema::hasColumn('appointments', $column))->toBeTrue();
    }
});

test('repair migration up method is idempotent when run again', function () {
    $migration = require database_path('migrations/2026_10_07_000002_repair_calendar_fields_and_service_workflow_schema.php');

    // Running up() again on already migrated database must not throw exceptions
    $migration->up();

    expect(Schema::hasColumn('services', 'workflow_type'))->toBeTrue()
        ->and(Schema::hasColumn('services', 'default_duration_minutes'))->toBeTrue()
        ->and(Schema::hasColumn('appointments', 'calendar_duration_minutes'))->toBeTrue();
});
