<?php

use App\Enums\RoleName;
use App\Mail\StaffVisitorMail;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Models\VisitorEmail;
use App\Services\RbacService;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function emailStaff(Staff $staff): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

    return $user;
}

function emailVisit(Visitor $visitor, Staff $staff): Visit
{
    return Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => Service::factory()]);
}

test('assigned staff sends escaped plain text email and records status', function () {
    Mail::fake();
    $staff = Staff::factory()->create();
    $user = emailStaff($staff);
    $visitor = Visitor::factory()->create(['email' => 'recipient@example.com']);
    $visit = emailVisit($visitor, $staff);

    $this->actingAs($user)->post(route('staff-visitors.email.store', $visitor), [
        'subject' => 'Tindak lanjut layanan',
        'message' => '<script>alert(1)</script> Pesan',
        'context_type' => 'visit',
        'context_id' => $visit->id,
    ])->assertRedirect()->assertSessionHas('success');

    Mail::assertSent(StaffVisitorMail::class, fn (StaffVisitorMail $mail) => $mail->hasTo('recipient@example.com') && $mail->mailMessage === '<script>alert(1)</script> Pesan');
    expect(VisitorEmail::first())->status->toBe('Sent');
});

test('assignment context and frontend recipient manipulation are rejected', function () {
    Mail::fake();
    $staff = Staff::factory()->create();
    $otherStaff = Staff::factory()->create();
    $user = emailStaff($staff);
    $visitor = Visitor::factory()->create(['email' => 'real@example.com']);
    emailVisit($visitor, $staff);
    $otherVisit = emailVisit($visitor, $otherStaff);

    $this->actingAs($user)->post(route('staff-visitors.email.store', $visitor), ['subject' => 'Valid subject', 'message' => 'Valid message', 'recipient' => 'attacker@example.com'])->assertSessionHasErrors('recipient');
    $this->actingAs($user)->post(route('staff-visitors.email.store', $visitor), ['subject' => 'Valid subject', 'message' => 'Valid message', 'context_type' => 'visit', 'context_id' => $otherVisit->id])->assertNotFound();
    Mail::assertNothingSent();
});

test('unassigned staff and missing or invalid visitor email are rejected', function () {
    Mail::fake();
    $staff = Staff::factory()->create();
    $user = emailStaff($staff);
    $other = Staff::factory()->create();
    $unassigned = Visitor::factory()->create(['email' => 'valid@example.com']);
    emailVisit($unassigned, $other);
    $invalid = Visitor::factory()->create(['email' => 'invalid']);
    emailVisit($invalid, $staff);

    $this->actingAs($user)->post(route('staff-visitors.email.store', $unassigned), ['subject' => 'Valid subject', 'message' => 'Valid message'])->assertForbidden();
    $this->actingAs($user)->post(route('staff-visitors.email.store', $invalid), ['subject' => 'Valid subject', 'message' => 'Valid message'])->assertUnprocessable();
    Mail::assertNothingSent();
});

test('subject message and duplicate rate are limited', function () {
    Mail::fake();
    $staff = Staff::factory()->create();
    $user = emailStaff($staff);
    $visitor = Visitor::factory()->create(['email' => 'recipient@example.com']);
    emailVisit($visitor, $staff);

    $this->actingAs($user)->post(route('staff-visitors.email.store', $visitor), ['subject' => 'x', 'message' => ''])->assertSessionHasErrors(['subject', 'message']);
    foreach (range(1, 4) as $index) {
        $this->actingAs($user)->post(route('staff-visitors.email.store', $visitor), ['subject' => "Message {$index}", 'message' => 'Valid message'])->assertRedirect();
    }
    $this->actingAs($user)->post(route('staff-visitors.email.store', $visitor), ['subject' => 'Message 5', 'message' => 'Valid message'])->assertTooManyRequests();
    Mail::assertSentCount(4);
});
