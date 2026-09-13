<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('authenticated verified users are redirected from legacy feedback page to service monitoring', function () {
    $administrator = User::factory()->create([
        'email_verified_at' => now(),
    ]);
    $administrator->assignRole(RoleName::ADMINISTRATOR);

    $this->actingAs($administrator)
        ->get('/feedback')
        ->assertRedirect('/monitoring-layanan');
});

test('legacy feedback page redirect remains protected by authentication', function () {
    $this->get('/feedback')->assertRedirect(route('login'));
});

test('admin feedback routes are removed', function () {
    expect(Route::has('feedback.index'))->toBeFalse()
        ->and(Route::has('feedback.show'))->toBeFalse()
        ->and(Route::has('feedback.destroy'))->toBeFalse()
        ->and(Route::has('feedback.export'))->toBeFalse();
});
