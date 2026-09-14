<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\HistoryClaim;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VisitorHistoryLinkService
{
    public function approve(HistoryClaim $claim, User $reviewer, Visit|Appointment $meeting, string $reason): HistoryClaim
    {
        return DB::transaction(function () use ($claim, $reviewer, $meeting, $reason): HistoryClaim {
            $lockedClaim = HistoryClaim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($lockedClaim->status === 'Approved') {
                return $lockedClaim;
            }

            if ($lockedClaim->status !== 'Pending') {
                throw new InvalidArgumentException('Permohonan klaim sudah diproses.');
            }

            $user = User::query()->lockForUpdate()->findOrFail($lockedClaim->user_id);
            if ($user->email_verified_at === null) {
                throw new InvalidArgumentException('Email pemohon belum diverifikasi.');
            }

            $visitor = Visitor::query()->lockForUpdate()->findOrFail($meeting->visitor_id);
            if ($visitor->user_id !== null && $visitor->user_id !== $user->id) {
                throw new InvalidArgumentException('Riwayat telah dimiliki akun lain.');
            }

            $ownedVisitor = Visitor::query()->lockForUpdate()->where('user_id', $user->id)->first();
            if ($ownedVisitor !== null && $ownedVisitor->id !== $visitor->id) {
                throw new InvalidArgumentException('Profil pemohon berkonflik dengan riwayat terpilih.');
            }

            $visitor->update(['user_id' => $user->id]);
            $lockedClaim->update([
                'status' => 'Approved',
                'visit_id' => $meeting instanceof Visit ? $meeting->id : null,
                'appointment_id' => $meeting instanceof Appointment ? $meeting->id : null,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'decision_reason' => $reason,
            ]);

            return $lockedClaim->refresh();
        }, 3);
    }

    public function reject(HistoryClaim $claim, User $reviewer, string $reason): HistoryClaim
    {
        return DB::transaction(function () use ($claim, $reviewer, $reason): HistoryClaim {
            $lockedClaim = HistoryClaim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($lockedClaim->status !== 'Pending') {
                return $lockedClaim;
            }

            $lockedClaim->update([
                'status' => 'Rejected',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'decision_reason' => $reason,
            ]);

            return $lockedClaim->refresh();
        }, 3);
    }
}
