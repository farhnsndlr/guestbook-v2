<?php

use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\MeetingAssignmentService;
use App\Services\PublicGuestbookService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use App\Services\VisitQueueService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

test('mysql concurrent pic requests issue once with one winning assignment', function (bool $differentPic): void {
    if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'guestbook_test' || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requires isolated MySQL and pcntl.');
    }
    // RefreshDatabase wraps tests in a transaction; commit fixtures so independent workers can see them.
    while (DB::transactionLevel() > 0) {
        DB::commit();
    }
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $team = presentServiceTeam($service);
    $staff = Staff::factory()->create(['user_id' => null]);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);
    $otherStaff = Staff::factory()->create(['user_id' => null]);
    app(TeamManagementService::class)->addMember($team, $otherStaff);
    app(StaffAssignmentService::class)->assign($otherStaff, $service->id);
    $actor = User::factory()->create();
    $visit = app(VisitQueueService::class)->create([
        'visitor_id' => Visitor::factory()->create()->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Created',
    ]);
    DB::table('service_queue_counters')->insert(['queue_date' => now('Asia/Jakarta')->toDateString(), 'queue_type' => 'walk_in', 'service_id' => $service->id, 'last_number' => 0]);
    DB::disconnect();
    $workers = [];
    $barriers = [];
    for ($i = 0; $i < 2; $i++) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('fork failed');
        }
        if ($pid === 0) {
            try {
                fclose($pair[0]);
                fread($pair[1], 1);
                DB::purge();
                app(MeetingAssignmentService::class)->assign($visit, $team, $differentPic && $i === 1 ? $otherStaff : $staff, $actor);
                DB::disconnect();
                exit(0);
            } catch (ValidationException $error) {
                exit($differentPic ? 2 : 1);
            } catch (Throwable $error) {
                fwrite(STDERR, $error->getMessage()."\n");
                exit(1);
            }
        }
        fclose($pair[1]);
        $barriers[] = $pair[0];
        $workers[] = $pid;
    }
    foreach ($barriers as $barrier) {
        fwrite($barrier, 'x');
        fclose($barrier);
    }
    $results = [];
    foreach ($workers as $pid) {
        pcntl_waitpid($pid, $status);
        $results[] = pcntl_wexitstatus($status);
    }
    sort($results);
    expect($results)->toBe($differentPic ? [0, 2] : [0, 0]);
    DB::purge();
    expect(DB::table('service_ticket_issuances')->count())->toBe(1)
        ->and($visit->assignmentHistories()->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1)
        ->and($visit->fresh()->ticket_number)->toBe('WT-01');
})->with([false, true]);

test('mysql parallel public submissions serialize registration identities', function (bool $sameKey): void {
    if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'guestbook_test' || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requires isolated MySQL and pcntl.');
    }
    while (DB::transactionLevel() > 0) {
        DB::commit();
    }
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
    ServiceHour::query()->updateOrCreate(['day_of_week' => 1], ['is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    $service = Service::factory()->create(['queue_prefix' => 'R']);
    presentServiceTeam($service);
    $data = ['registration_key' => (string) Str::uuid(), 'nama_lengkap' => 'Concurrency Test',
        'jenis_kelamin' => 'L', 'alamat' => 'Test', 'jenis_identitas' => 'NIK', 'nomor_identitas' => '1234567890123456',
        'telepon' => '08123456789', 'email' => 'test@example.test', 'instansi' => 'Test', 'jabatan' => 'Test', 'layanan_id' => $service->id];
    DB::disconnect();
    $workers = [];
    $barriers = [];
    for ($i = 0; $i < 2; $i++) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('fork failed');
        }
        if ($pid === 0) {
            fclose($pair[0]);
            fread($pair[1], 1);
            try {
                DB::purge();
                if (! $sameKey && $i === 1) {
                    $data['registration_key'] = (string) Str::uuid();
                }
                app(PublicGuestbookService::class)->registerWalkIn($data);
                DB::disconnect();
                exit(0);
            } catch (Throwable $error) {
                fwrite(STDERR, $error->getMessage()."\n");
                exit(1);
            }
        }
        fclose($pair[1]);
        $barriers[] = $pair[0];
        $workers[] = $pid;
    }
    foreach ($barriers as $barrier) {
        fwrite($barrier, 'x');
        fclose($barrier);
    }
    foreach ($workers as $pid) {
        pcntl_waitpid($pid, $status);
        expect(pcntl_wexitstatus($status))->toBe(0);
    }
    DB::purge();
    expect(Visit::where('service_id', $service->id)->count())->toBe($sameKey ? 1 : 2)
        ->and(DB::table('service_ticket_issuances')->count())->toBe(0);
})->with([true, false]);
