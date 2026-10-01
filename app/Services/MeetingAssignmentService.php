<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeetingAssignmentService
{
    public function __construct(private NotificationService $notifications) {}

    public function assign(Visit|Appointment $meeting, Team $team, Staff $staff, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($meeting, $team, $staff, $actor, $reason) {
            $meeting = $this->lockMeeting($meeting);
            $this->guardMutable($meeting);
            $team = Team::withTrashed()->lockForUpdate()->findOrFail($team->id);
            $staff = Staff::withTrashed()->lockForUpdate()->findOrFail($staff->id);
            $this->guardEligible($meeting, $team, $staff);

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

            DB::afterCommit(fn () => $this->notifyChange($meeting, $previousStaff, $staff, $actor));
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
            DB::afterCommit(fn () => $this->notifyChange($meeting, $previousStaff, null, $actor));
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

        $this->guardEligible(
            $meeting,
            Team::withTrashed()->lockForUpdate()->findOrFail($meeting->team_id),
            Staff::withTrashed()->lockForUpdate()->findOrFail($meeting->staff_id),
        );
    }

    private function guardEligible(Visit|Appointment $meeting, Team $team, Staff $staff): void
    {
        $eligible = $team->is_active && ! $team->trashed() && $staff->is_active && ! $staff->trashed()
            && $team->activeServices()->whereKey($meeting->service_id)->lockForUpdate()->first() !== null
            && $team->activeStaff()->whereKey($staff->id)->lockForUpdate()->first() !== null;

        if (! $eligible) {
            throw new \InvalidArgumentException('Tim atau pegawai tidak aktif atau tidak memenuhi penugasan layanan.');
        }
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

    private function notifyChange(Visit|Appointment $meeting, ?Staff $previous, ?Staff $new, User $actor): void
    {
        $activity = $meeting instanceof Visit ? 'kunjungan' : 'janji temu';
        $service = $meeting->service?->name ?? '-';
        $url = route($meeting instanceof Visit ? 'visits.show' : 'appointments.show', $meeting);
        if ($previous !== null && $previous->id !== $new?->id && $previous->user_id !== $actor->id) {
            $change = $new === null ? 'dibatalkan' : 'dialihkan';
            $this->notifications->notifyStaff($previous, NotificationService::TYPE_MEETING_UNASSIGNED, 'Penugasan Pertemuan Diubah', "Penugasan {$activity} untuk layanan {$service} telah {$change}.", $url);
        }
        if ($new !== null && $new->id !== $previous?->id && $new->user_id !== $actor->id) {
            $this->notifications->notifyStaff($new, NotificationService::TYPE_MEETING_ASSIGNED, 'Pertemuan Ditugaskan kepada Anda', "Anda ditugaskan menangani {$activity} untuk layanan {$service}.", $url);
        }
    }
}
