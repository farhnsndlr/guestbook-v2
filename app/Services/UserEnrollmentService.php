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
        try {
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
        } catch (\Illuminate\Database\QueryException $e) {
            // Unique-constraint race: another request linked this Staff profile
            // between our read and write. The transaction rolls back, so no
            // partial state remains. Surface the same friendly error.
            if ($this->isUniqueViolation($e)) {
                throw new \InvalidArgumentException('Profil pegawai ini sudah terhubung dengan akun lain.');
            }

            throw $e;
        }
    }

    /**
     * Update a user's account data and role in one transaction.
     *
     * - Role change to Staff requires an existing Staff profile id (validated
     *   upstream); the user is linked to it.
     * - Any other role detaches the user's Staff profile link (master data is
     *   kept). Optional password is hashed via the model's 'hashed' cast.
     * - A changed email resets verification, mirroring the settings profile
     *   flow. The linked profile (Staff/Visitor) is kept in sync for the
     *   ordinary personal fields, so an account edit reflects everywhere.
     */
    public function updateUser(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $attributes = [
                'name' => $data['name'],
                'email' => $data['email'],
            ];

            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
            }

            $user->update($attributes);

            if ($user->wasChanged('email')) {
                $user->forceFill(['email_verified_at' => null])->save();
            }

            $this->updateProfile($user, $data['profile'] ?? []);

            $role = $data['role'];

            if ($role === RoleName::STAFF->value) {
                $this->enrollAsStaff($user, $data['staff_id']);
            } else {
                $this->enrollAsOperational($user, $role);
            }

            return $user->fresh();
        });
    }

    /**
     * Create a user and assign its role in one transaction. A Staff role links
     * an existing Staff master profile; any other role detaches nothing (new
     * account). No new Staff/Visitor master records are ever created.
     *
     * @throws \InvalidArgumentException when the Staff profile is missing or already linked.
     */
    public function createUser(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            if ($data['role'] === RoleName::STAFF->value) {
                $this->enrollAsStaff($user, $data['staff_id']);
            } else {
                $user->syncRoles($data['role']);
            }

            return $user->fresh();
        });
    }

    /**
     * Sync ordinary personal fields onto the user's linked profile.
     *
     * Only non-sensitive fields that already exist on the profile are copied;
     * identity numbers and other sensitive values are never touched. Staff
     * keeps its own name/email (master data); its link id is preserved on role
     * change. A missing profile is left untouched.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data = []): User
    {
        return DB::transaction(function () use ($user, $data) {
            $profile = $user->staff ?? $user->visitor;

            if ($profile && ! $profile instanceof Staff) {
                $attributes = array_intersect_key($data, array_flip([
                    'name', 'phone', 'address', 'institution_name', 'gender',
                ]));
                // Guard the link: some visitor records still carry a null
                // user_id from the guestbook flow.
                $attributes['user_id'] = $user->id;
                $profile->update($attributes);
            }

            return $user->fresh();
        });
    }

    private function isUniqueViolation(\Illuminate\Database\QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'unique') || $e->getCode() === '23000';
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
