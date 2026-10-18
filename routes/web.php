<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\HistoryClaimController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\LeadershipCorrespondenceController;
use App\Http\Controllers\LeadershipServiceAvailabilityController;
use App\Http\Controllers\MeetingAssignmentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\Public\GuestbookController;
use App\Http\Controllers\Public\PublicFeedbackController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\SecretaryDashboardController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ServiceHourController;
use App\Http\Controllers\ServiceMonitoringController;
use App\Http\Controllers\ServiceOwnershipController;
use App\Http\Controllers\ServiceStaffMappingController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffVisitorController;
use App\Http\Controllers\TeamAttendanceController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\VisitorController;
use App\Http\Controllers\VisitorEmailController;
use App\Http\Controllers\VisitOwnershipConfirmationController;
use App\Models\ServiceHour;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $check = ServiceHour::checkIsOpen(now()->setTimezone('Asia/Jakarta'));

    return Inertia::render('public/home', [
        'isClosed' => ! $check['is_open'],
        'closedReason' => $check['reason'],
        'closedMessage' => $check['message'],
        'scheduleSummary' => ServiceHour::getActiveScheduleSummary(),
    ]);
})->name('home');

// Google OAuth Routes
Route::get('auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Public Guestbook Routes
Route::get('guestbook', [GuestbookController::class, 'create'])->name('guestbook.create');
Route::post('guestbook', [GuestbookController::class, 'store'])->name('guestbook.store');
Route::get('guestbook/institutions', [GuestbookController::class, 'institutions'])->middleware('throttle:60,1')->name('guestbook.institutions.index');
Route::post('guestbook/institutions', [GuestbookController::class, 'storeInstitution'])->middleware('throttle:30,1')->name('guestbook.institutions.store');
Route::get('konfirmasi-riwayat/{token}', [VisitOwnershipConfirmationController::class, 'show'])->name('visit-ownership-confirmations.show');
Route::post('konfirmasi-riwayat/{token}', [VisitOwnershipConfirmationController::class, 'store'])
    ->middleware(['auth', 'verified', 'throttle:5,10'])
    ->name('visit-ownership-confirmations.store');

// Public Feedback Routes (Walk-in QR feedback)
Route::get('feedback/{token}', [PublicFeedbackController::class, 'show'])->name('public.feedback.show');
Route::post('feedback/{token}', [PublicFeedbackController::class, 'store'])->name('public.feedback.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('dashboard/calendar', [DashboardController::class, 'calendar'])->name('dashboard.calendar');
    Route::get('riwayat/export', [HistoryController::class, 'export'])->name('history.export');
    Route::get('riwayat', [HistoryController::class, 'index'])->name('history.index');
    Route::post('riwayat/klaim', [HistoryClaimController::class, 'store'])->middleware('throttle:3,60')->name('history-claims.store');
    Route::get('permohonan-riwayat', [HistoryClaimController::class, 'index'])->name('history-claims.index');
    Route::put('permohonan-riwayat/{historyClaim}', [HistoryClaimController::class, 'review'])->name('history-claims.review');
    Route::redirect('feedback', '/monitoring-layanan')->name('feedback.redirect');
    Route::get('feedback-saya', [FeedbackController::class, 'visitorIndex'])->name('visitor.feedback.index');
    Route::get('feedback-saya/{feedback}', [FeedbackController::class, 'visitorShow'])->name('visitor.feedback.show');
    Route::get('monitoring-layanan', [ServiceMonitoringController::class, 'index'])->name('service-monitoring.index');
    Route::get('monitoring-layanan/export', [ServiceMonitoringController::class, 'export'])->name('service-monitoring.export');
    Route::get('monitoring-layanan/{service}', [ServiceMonitoringController::class, 'show'])->name('service-monitoring.show');

    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])
        ->name('notifications.destroy');

    Route::resource('users', UserManagementController::class);
    Route::post('users/{user}/role', [UserManagementController::class, 'updateRole'])->name('users.role');

    Route::resource('teams', TeamController::class);
    Route::resource('positions', PositionController::class);
    Route::resource('services', ServiceController::class);
    Route::get('service-staff-mapping', [ServiceStaffMappingController::class, 'index'])->name('service-staff-mapping.index');
    Route::get('service-ownership', [ServiceOwnershipController::class, 'index'])->name('service-ownership.index');
    Route::put('service-ownership/{service}', [ServiceOwnershipController::class, 'update'])->name('service-ownership.update');
    Route::apiResource('institutions', InstitutionController::class)->only(['index', 'store']);
    Route::get('service-hours', [ServiceHourController::class, 'index'])->name('service-hours.index');
    Route::put('service-hours', [ServiceHourController::class, 'update'])->name('service-hours.update');
    Route::resource('staff', StaffController::class);
    Route::get('team-attendances/export', [TeamAttendanceController::class, 'export'])->name('team-attendances.export');
    Route::resource('team-attendances', TeamAttendanceController::class)
        ->only(['index', 'store', 'update'])
        ->parameters(['team-attendances' => 'attendance']);
    Route::get('pegawai/pengunjung', [StaffVisitorController::class, 'index'])->name('staff-visitors.index');
    Route::get('pegawai/pengunjung/{visitor}', [StaffVisitorController::class, 'show'])->name('staff-visitors.show');
    Route::post('pegawai/pengunjung/{visitor}/email', [VisitorEmailController::class, 'store'])
        ->middleware('throttle:5,10')
        ->name('staff-visitors.email.store');
    Route::get('visitors/export', [VisitorController::class, 'export'])->name('visitors.export');
    Route::resource('visitors', VisitorController::class);
    Route::get('secretary/dashboard', [SecretaryDashboardController::class, 'index'])->name('secretary.dashboard');
    Route::get('secretary/statistics', [SecretaryDashboardController::class, 'statistics'])->name('secretary.statistics');
    Route::post('leadership-service/open', [LeadershipServiceAvailabilityController::class, 'open'])->name('leadership-service.open');
    Route::post('leadership-service/close', [LeadershipServiceAvailabilityController::class, 'close'])->name('leadership-service.close');
    Route::post('leadership-service/activate', [LeadershipServiceAvailabilityController::class, 'activate'])->name('leadership-service.activate');
    Route::post('leadership-service/deactivate', [LeadershipServiceAvailabilityController::class, 'deactivate'])->name('leadership-service.deactivate');
    Route::get('leadership-correspondences', [LeadershipCorrespondenceController::class, 'index'])->name('leadership-correspondences.index');
    Route::get('leadership-correspondences/export', [LeadershipCorrespondenceController::class, 'export'])->name('leadership-correspondences.export');
    Route::get('leadership-correspondences/{leadershipCorrespondence}/letter', [LeadershipCorrespondenceController::class, 'downloadLetter'])->name('leadership-correspondences.letter.download');
    Route::get('leadership-correspondences/{leadershipCorrespondence}/letter/preview', [LeadershipCorrespondenceController::class, 'previewLetter'])->name('leadership-correspondences.letter.preview');
    Route::get('leadership-correspondences/{leadershipCorrespondence}', [LeadershipCorrespondenceController::class, 'show'])->name('leadership-correspondences.show');
    Route::resource('appointments', AppointmentController::class);
    Route::get('janji-temu', [AppointmentController::class, 'createVisitor'])->name('appointments.visitor.create');
    Route::get('daftar-antrean', [QueueController::class, 'index'])->name('queues.index');
    Route::resource('visits', VisitController::class);
    Route::post('visits/{visit}/feedback', [FeedbackController::class, 'store'])->name('feedback.store');
    Route::post('appointments/{appointment}/feedback', [FeedbackController::class, 'storeAppointment'])->name('feedback.appointment.store');

    foreach (['visits' => 'visit', 'appointments' => 'appointment'] as $prefix => $parameter) {
        Route::scopeBindings()->prefix("{$prefix}/{{$parameter}}/leadership-correspondence/{leadershipCorrespondence}")->name("{$prefix}.leadership-correspondence.")->group(function () {
            Route::patch('verify', [LeadershipCorrespondenceController::class, 'verify'])->name('verify');
            Route::patch('approve', [LeadershipCorrespondenceController::class, 'approve'])->name('approve');
            Route::patch('reject', [LeadershipCorrespondenceController::class, 'reject'])->name('reject');
            Route::patch('request-revision', [LeadershipCorrespondenceController::class, 'requestRevision'])->name('request-revision');
            Route::patch('forward', [LeadershipCorrespondenceController::class, 'forwardToLeadership'])->name('forward');
            Route::patch('response', [LeadershipCorrespondenceController::class, 'recordResponse'])->name('response');
            Route::patch('complete', [LeadershipCorrespondenceController::class, 'complete'])->name('complete');
            Route::patch('director-email', [LeadershipCorrespondenceController::class, 'updateDirectorEmail'])->name('director-email');
        });
    }

    Route::patch('leadership-correspondences/{leadershipCorrespondence}/director-email', [LeadershipCorrespondenceController::class, 'updateDirectorEmail'])->name('leadership-correspondences.director-email');

    Route::prefix('visits/{visit}')->name('visits.')->group(function () {
        Route::get('assignment-options', [MeetingAssignmentController::class, 'visitOptions'])->name('assignment-options');
        Route::put('assignment', [MeetingAssignmentController::class, 'assignVisit'])->name('assignment.update');
        Route::delete('assignment', [MeetingAssignmentController::class, 'unassignVisit'])->name('assignment.destroy');
        Route::get('letter', [VisitController::class, 'downloadLetter'])->name('letter.download');
        Route::get('letter/preview', [VisitController::class, 'previewLetter'])->name('letter.preview');
        Route::post('letter', [VisitController::class, 'uploadLetter'])->name('letter.upload');
        Route::delete('letter', [VisitController::class, 'deleteLetter'])->name('letter.delete');
        Route::post('verify', [VisitController::class, 'verify'])->name('verify');
        Route::post('start-service', [VisitController::class, 'startService'])->name('start-service');
        Route::post('complete', [VisitController::class, 'complete'])->name('complete');
        Route::put('service-result', [VisitController::class, 'recordResult'])->name('service-result.update');
    });

    Route::prefix('appointments/{appointment}')->name('appointments.')->group(function () {
        Route::get('assignment-options', [MeetingAssignmentController::class, 'appointmentOptions'])->name('assignment-options');
        Route::put('assignment', [MeetingAssignmentController::class, 'assignAppointment'])->name('assignment.update');
        Route::delete('assignment', [MeetingAssignmentController::class, 'unassignAppointment'])->name('assignment.destroy');
        Route::post('approve', [AppointmentController::class, 'approve'])->name('approve');
        Route::post('dispose', [AppointmentController::class, 'dispose'])->name('dispose');
        Route::post('reject', [AppointmentController::class, 'reject'])->name('reject');
        Route::post('cancel', [AppointmentController::class, 'cancel'])->name('cancel');
        Route::post('reschedule', [AppointmentController::class, 'reschedule'])->name('reschedule');
        Route::post('no-show', [AppointmentController::class, 'markNoShow'])->name('no-show');
        Route::post('start', [AppointmentController::class, 'start'])->name('start');
        Route::post('complete', [AppointmentController::class, 'complete'])->name('complete');
        Route::put('service-result', [AppointmentController::class, 'recordResult'])->name('service-result.update');
        Route::get('letter', [AppointmentController::class, 'downloadLetter'])->name('letter.download');
        Route::get('letter/preview', [AppointmentController::class, 'previewLetter'])->name('letter.preview');
        Route::post('letter', [AppointmentController::class, 'uploadLetter'])->name('letter.upload');
        Route::delete('letter', [AppointmentController::class, 'deleteLetter'])->name('letter.delete');
    });

    Route::prefix('staff/{staff}')->name('staff.')->group(function () {
        Route::post('services', [StaffController::class, 'assignService'])->name('services.assign');
        Route::delete('services/{service}', [StaffController::class, 'removeService'])->name('services.remove');
        Route::post('teams', [StaffController::class, 'assignTeams'])->name('teams.assign');
        Route::delete('teams/{team}', [StaffController::class, 'removeTeam'])->name('teams.remove');
    });
});

require __DIR__.'/settings.php';
