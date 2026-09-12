<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Carbon\Carbon;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('assigned staff records completed visit result with server identity and timestamp', function () {
    Carbon::setTestNow('2026-09-09 10:15:00');
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $user->id]);
    $visit = Visit::factory()->completed()->create(['staff_id' => $staff->id]);

    $this->actingAs($user)->put(route('visits.service-result.update', $visit), [
        'meeting_result' => 'Dokumen dinyatakan lengkap.',
        'follow_up' => 'Terbitkan rekomendasi.',
        'follow_up_status' => 'Dalam Proses',
        'result_recorded_by' => 999,
        'result_recorded_at' => '2000-01-01 00:00:00',
    ])->assertRedirect();

    $visit->refresh();
    expect($visit->meeting_result)->toBe('Dokumen dinyatakan lengkap.')
        ->and($visit->result_recorded_by)->toBe($user->id)
        ->and($visit->result_recorded_at?->equalTo(now()))->toBeTrue();
});

test('staff cannot record another staff appointment result', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    Staff::factory()->create(['user_id' => $user->id]);
    $appointment = Appointment::factory()->create(['status' => 'Completed']);

    $this->actingAs($user)->put(route('appointments.service-result.update', $appointment), [
        'meeting_result' => 'Tidak boleh tersimpan.',
        'follow_up_status' => 'Tidak Ada',
    ])->assertForbidden();

    expect($appointment->fresh()->meeting_result)->toBeNull();
});

test('result can only be recorded after lifecycle completion', function () {
    $administrator = User::factory()->create();
    $administrator->assignRole(RoleName::ADMINISTRATOR->value);
    $visit = Visit::factory()->create(['visit_status' => 'In Service']);

    $this->actingAs($administrator)->put(route('visits.service-result.update', $visit), [
        'meeting_result' => 'Terlalu awal.',
        'follow_up_status' => 'Tidak Ada',
    ])->assertForbidden();
});
