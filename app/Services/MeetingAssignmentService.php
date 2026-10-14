<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeetingAssignmentService
{
    public function __construct(private NotificationService $notifications, private ServiceAvailabilityService $availability) {}

    public function assign(Visit|Appointment $meeting, Team $team, Staff $staff, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($meeting, $team, $staff, $actor, $reason) {
            if ($meeting instanceof Visit) {
                $meeting = $this->lockVisit($meeting, [$team->id]);
            } else {
                $this->availability->lockTeams([$team->id]);
                $meeting = $this->lockMeeting($meeting);
            }
            $this->guardMutable($meeting);
            $team = Team::withTrashed()->findOrFail($team->id);
            $staff = Staff::withTrashed()->lockForUpdate()->findOrFail($staff->id);
            $this->guardEligible($meeting, $team, $staff);
            if ($meeting instanceof Visit && ! $this->availability->isTeamAvailableForVisit($team, $meeting)) {
                throw new \InvalidArgumentException('Tim tidak tersedia pada tanggal kunjungan.');
            }

            $isReassignment = $meeting->team_id !== null || $meeting->staff_id !== null;
            if ($meeting->team_id === $team->id && $meeting->staff_id === $staff->id) {
                return;
            }
            if ($isReassignment && blank($reason)) {
                throw new \InvalidArgumentException('Alasan wajib diisi untuk penugasan ulang.');
            }

            $previousStaff = $meeting->staff;
            $meeting->assignmentHistories()->create([
                'previous_team_id' => $meeting->team_id,
                'new_team_id' => $team->id,
                'previous_staff_id' => $meeting->staff_id,
                'new_staff_id' => $staff->id,
                'action' => $isReassignment ? 'reassigned' : 'assigned',
                'reason' => $reason,
                'assigned_by' => $actor->id,
            ]);
            $meeting->update([
                'team_id' => $team->id,
                'staff_id' => $staff->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ]);

            if ($meeting instanceof Appointment && empty($meeting->ticket_number)) {
                app(VisitQueueService::class)->issueTicketForAppointment($meeting);
            }

            if ($meeting instanceof Appointment && $meeting->status === 'Approved' && $meeting->isCalendarEligible()) {
                app(GoogleCalendarOutboxService::class)->queueUpsert(
                    $meeting->fresh(['service', 'staff.user', 'visitor.user'])
                );
            }

            DB::afterCommit(fn () => $this->notifyChange($meeting, $previousStaff, $staff, $actor, $isReassignment ? 'reassigned' : 'assigned', $reason, $team));
        }, 3);
    }

    public function unassign(Visit|Appointment $meeting, User $actor, ?string $reason): void
    {
        if (blank($reason)) {
            throw new \InvalidArgumentException('Alasan wajib diisi untuk melepas penugasan.');
        }

        DB::transaction(function () use ($meeting, $actor, $reason) {
            $meeting = $this->lockMeeting($meeting);
            $this->guardMutable($meeting);
            if ($meeting->team_id === null && $meeting->staff_id === null) {
                return;
            }

            $previousStaff = $meeting->staff;
            $meeting->assignmentHistories()->create([
                'previous_team_id' => $meeting->team_id,
                'new_team_id' => null,
                'previous_staff_id' => $meeting->staff_id,
                'new_staff_id' => null,
                'action' => 'unassigned',
                'reason' => $reason,
                'assigned_by' => $actor->id,
            ]);
            $meeting->update(['team_id' => null, 'staff_id' => null, 'assigned_by' => null, 'assigned_at' => null]);

            if ($meeting instanceof Appointment && $meeting->status === 'Approved' && $meeting->isCalendarEligible()) {
                app(GoogleCalendarOutboxService::class)->queueUpsert(
                    $meeting->fresh(['service', 'staff.user', 'visitor.user'])
                );
            }

            DB::afterCommit(fn () => $this->notifyChange($meeting, $previousStaff, null, $actor, 'unassigned', $reason, null));
        }, 3);
    }

    public function hasCompleteAssignment(Visit|Appointment $meeting): bool
    {
        try {
            $this->guardCompleteAssignment($meeting);

            return true;
        } catch (\InvalidArgumentException $exception) {
            return false;
        }
    }

    public function canAssign(Visit|Appointment $meeting): bool
    {
        try {
            $this->guardMutable($meeting);

            return true;
        } catch (\InvalidArgumentException $exception) {
            return false;
        }
    }

    /** @param array{staff_id?: string|null, service_id?: string} $data */
    public function staffForUpdate(Visit|Appointment $meeting, array $data, User $actor): ?string
    {
        if (! $this->canAssign($meeting)) {
            if ((array_key_exists('staff_id', $data) && $data['staff_id'] !== $meeting->staff_id)
                || (isset($data['service_id']) && $data['service_id'] !== $meeting->service_id)) {
                $this->guardMutable($meeting);
            }

            return $meeting->staff_id;
        }

        $isNewAssignment = $meeting->staff_id === null || $meeting->team_id !== null || $meeting->assigned_at !== null || $meeting->assigned_by !== null;
        $visitorEdit = $meeting instanceof Appointment && $meeting->status === 'Pending'
            && $actor->hasRole(RoleName::REGISTERED_VISITOR->value);
        if (! $visitorEdit && $isNewAssignment && array_key_exists('staff_id', $data) && $data['staff_id'] !== $meeting->staff_id) {
            throw ValidationException::withMessages(['staff_id' => 'Gunakan penugasan untuk mengubah pegawai penanggung jawab.']);
        }

        $serviceId = $data['service_id'] ?? $meeting->service_id;
        $clearVisitorAssignment = $visitorEdit && ($isNewAssignment || $serviceId !== $meeting->service_id);
        if ($clearVisitorAssignment || $serviceId !== $meeting->service_id) {
            $candidate = clone $meeting;
            $candidate->service_id = $serviceId;
            $compatible = $isNewAssignment
                ? $this->hasCompleteAssignment($candidate)
                : $meeting->staff()->where('is_active', true)->whereHas('services', fn ($query) => $query->whereKey($serviceId))->exists();
            if ($clearVisitorAssignment || ! $compatible) {
                $this->unassign($meeting, $actor, 'Layanan diubah');
                $meeting->refresh();

                return null;
            }
        }

        if ($isNewAssignment) {
            return $meeting->staff_id;
        }

        $staffId = array_key_exists('staff_id', $data) ? $data['staff_id'] : $meeting->staff_id;
        if ($staffId !== null) {
            $staff = Staff::query()->whereKey($staffId)->where('is_active', true)
                ->whereHas('services', fn ($query) => $query->whereKey($serviceId))->first();
            if ($staff === null) {
                throw new \InvalidArgumentException('Pegawai tidak aktif atau tidak menangani layanan yang dipilih.');
            }
        }

        return $staffId;
    }

    public function guardCompleteAssignment(Visit|Appointment $meeting): void
    {
        if ($meeting->team_id === null && $meeting->staff_id !== null && $meeting->assigned_at === null && $meeting->assigned_by === null) {
            if ($meeting instanceof Visit) {
                return;
            }

            $staffIsValid = $meeting->staff()
                ->where('is_active', true)
                ->whereHas('services', fn ($query) => $query->whereKey($meeting->service_id))
                ->exists();

            if (! $staffIsValid) {
                throw new \InvalidArgumentException('Pegawai tujuan tidak aktif atau tidak menangani layanan ini.');
            }

            return;
        }
        if ($meeting->team_id === null || $meeting->staff_id === null || $meeting->assigned_at === null) {
            throw new \InvalidArgumentException('Tim dan pegawai penanggung jawab wajib ditetapkan.');
        }

        $team = Team::withTrashed()->find($meeting->team_id);
        $staff = Staff::withTrashed()->find($meeting->staff_id);

        if (! $team || ! $staff) {
            throw new \InvalidArgumentException('Tim atau pegawai penanggung jawab tidak ditemukan.');
        }

        $this->guardEligible(
            $meeting,
            $team,
            $staff,
        );
    }

    private function guardEligible(Visit|Appointment $meeting, Team $team, Staff $staff): void
    {
        $eligible = $team->is_active && ! $team->trashed() && $staff->is_active && ! $staff->trashed()
            && $team->activeServices()->whereKey($meeting->service_id)->first() !== null
            && $team->activeStaff()->whereKey($staff->id)->first() !== null;

        if (! $eligible) {
            throw new \InvalidArgumentException('Tim atau pegawai tidak aktif atau tidak memenuhi penugasan layanan.');
        }

        // Leadership Workflow Guard: must be SEKPRI team and staff must hold Sekretaris Pimpinan role
        $service = $meeting->relationLoaded('service') ? $meeting->service : Service::find($meeting->service_id);
        if ($service && $service->isLeadershipCorrespondence()) {
            if ($team->code !== 'SEKPRI') {
                throw new \InvalidArgumentException('Layanan Korespondensi Pimpinan hanya dapat ditugaskan ke Unit Kerja Sekretariat Pimpinan (SEKPRI).');
            }

            $user = $staff->relationLoaded('user') ? $staff->user : $staff->user;
            if (! $user || ! $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
                throw new \InvalidArgumentException('Penanggung jawab layanan Korespondensi Pimpinan harus memiliki peran Sekretaris Pimpinan.');
            }
        }
    }

    /** @param list<string> $candidateTeamIds */
    public function lockVisit(Visit $visit, array $candidateTeamIds = []): Visit
    {
        $snapshot = $visit->fresh();
        $teamIds = [...$candidateTeamIds, ...$snapshot->service->teams()->pluck('teams.id')->all()];
        if ($snapshot->team_id !== null) {
            $teamIds[] = $snapshot->team_id;
        }
        $this->availability->lockTeams($teamIds);
        $locked = Visit::query()->lockForUpdate()->findOrFail($visit->id);
        if ($locked->service_id !== $snapshot->service_id || ($locked->team_id !== null && ! in_array($locked->team_id, $teamIds, true))) {
            throw new \InvalidArgumentException('Penugasan berubah. Muat ulang kunjungan.');
        }

        return $locked;
    }

    private function lockMeeting(Visit|Appointment $meeting): Visit|Appointment
    {
        return $meeting::query()->lockForUpdate()->findOrFail($meeting->id);
    }

    private function guardMutable(Visit|Appointment $meeting): void
    {
        $mutableStatuses = $meeting instanceof Visit
            ? [VisitStatus::CREATED->value, VisitStatus::VERIFIED->value, VisitStatus::CHECKED_IN->value, VisitStatus::WAITING->value]
            : [AppointmentStatus::PENDING->value, AppointmentStatus::APPROVED->value, AppointmentStatus::RESCHEDULED->value];
        $status = $meeting instanceof Visit ? $meeting->visit_status : $meeting->status;
        if (! in_array($status, $mutableStatuses, true) || $meeting->started_at !== null) {
            throw new \InvalidArgumentException('Penugasan tidak dapat diubah setelah pertemuan dimulai atau selesai.');
        }
    }

    private function notifyChange(
        Visit|Appointment $meeting,
        ?Staff $previous,
        ?Staff $new,
        User $actor,
        string $action = 'assigned',
        ?string $reason = null,
        ?Team $destinationTeam = null,
    ): void {
        $meeting->loadMissing(['visitor', 'service', 'team']);
        $activity = $meeting instanceof Visit ? 'kunjungan' : 'janji temu';
        $service = $meeting->service?->name ?? '-';
        $url = route($meeting instanceof Visit ? 'visits.show' : 'appointments.show', $meeting);
        $reference = $this->meetingReference($meeting);
        $visitorName = $meeting->visitor?->name ?? 'Pengunjung';
        $dateTime = $this->meetingDateTime($meeting);
        $teamName = $destinationTeam?->name ?? $meeting->team?->name ?? '-';

        if ($previous !== null && $previous->id !== $new?->id && $previous->user_id !== $actor->id) {
            $change = $new === null ? 'dibatalkan' : 'dialihkan';
            $previousDetails = [
                'Referensi' => $reference,
                'Pengunjung' => $visitorName,
                'Waktu' => $dateTime,
                'Layanan' => $service,
                'Tim Kerja' => $teamName,
                'Pegawai Ditugaskan' => $new?->name ?? '-',
                'Alasan' => $reason ?: '-',
            ];
            $this->notifications->notifyStaff(
                $previous,
                NotificationService::TYPE_MEETING_UNASSIGNED,
                'Penugasan Pertemuan Diubah',
                "Penugasan {$activity} untuk layanan {$service} telah {$change}.",
                $url,
                'Buka di Aplikasi',
                $previousDetails,
            );
        }

        if ($new !== null && $new->id !== $previous?->id && $new->user_id !== $actor->id) {
            $newDetails = [
                'Referensi' => $reference,
                'Pengunjung' => $visitorName,
                'Waktu' => $dateTime,
                'Layanan' => $service,
                'Tim Kerja' => $teamName,
                'Pegawai Ditugaskan' => $new->name,
                'Alasan' => $reason ?: '-',
            ];
            $this->notifications->notifyStaff(
                $new,
                NotificationService::TYPE_MEETING_ASSIGNED,
                'Pertemuan Ditugaskan kepada Anda',
                "Anda ditugaskan menangani {$activity} untuk layanan {$service}.",
                $url,
                'Buka di Aplikasi',
                $newDetails,
            );
        }
    }

    private function meetingReference(Visit|Appointment $meeting): string
    {
        if ($meeting instanceof Visit) {
            return $meeting->ticket_number
                ?? ($meeting->queue_number ? $meeting->queueLabel() : strtoupper(substr($meeting->id, 0, 8)));
        }

        return $meeting->ticket_number
            ?? ($meeting->visit?->queueLabel() ?? 'B-'.strtoupper(substr($meeting->id, 0, 8)));
    }

    private function meetingDateTime(Visit|Appointment $meeting): string
    {
        if ($meeting instanceof Visit) {
            $dt = $meeting->arrived_at ?? $meeting->queue_date ?? $meeting->created_at;

            return $dt ? $dt->translatedFormat('l, d F Y, H:i').' WIB' : '-';
        }

        return $meeting->scheduled_at ? $meeting->scheduled_at->translatedFormat('l, d F Y, H:i').' WIB' : '-';
    }
}
