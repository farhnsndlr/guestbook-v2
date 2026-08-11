<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserEnrollmentService
{
    /**
     * Enroll a user as Staff, linking them to an existing Staff profile.
     * Both role assignment and profile linking happen in one transaction so a
     * failure never leaves a Staff user with an unlinked profile.
     *
     * @throws \InvalidArgumentException when the profile is missing or already linked.
     */
    public function enrollAsStaff(User $user, string $staffId): User
    {
        return DB::transaction(function () use ($user, $staffId) {
            $staff = Staff::find($staffId);

            if (! $staff) {
                throw new \InvalidArgumentException('Profil pegawai tidak ditemukan.');
            }

            if ($staff->user_id !== null && $staff->user_id !== $user->id) {
                throw new \InvalidArgumentException('Profil pegawai ini sudah terhubung dengan akun lain.');
            }

            $user->syncRoles(RoleName::STAFF->value);
            $staff->update(['user_id' => $user->id]);

            return $user->fresh();
        });
    }

    /**
     * Enroll a user as an operational role that does not require a Staff
     * profile (Front Office) or as a Registered Visitor. Any existing Staff
     * profile link is detached (the profile itself is master data and is kept).
     */
    public function enrollAsOperational(User $user, string $role): User
    {
        return DB::transaction(function () use ($user, $role) {
            $user->syncRoles($role);

            if ($user->staff) {
                $user->staff->update(['user_id' => null]);
            }

            return $user->fresh();
        });
    }
}
