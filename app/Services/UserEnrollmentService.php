<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\QueryException;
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
                $staff->update([
                    'user_id' => $user->id,
                    'name' => $user->name,
                ]);

                return $user->fresh();
            });
        } catch (QueryException $e) {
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

            $role = $data['role'];

            if ($role === RoleName::STAFF->value) {
                if (! empty($data['staff_id'])) {
                    $this->enrollAsStaff($user, $data['staff_id']);
                    if (! empty($data['profile']['position_id'])) {
                        $user->staff?->update(['position_id' => $data['profile']['position_id']]);
                    }
                } elseif ($user->staff) {
                    $user->syncRoles(RoleName::STAFF->value);
                } elseif (! empty($data['profile']['position_id'])) {
                    $user->syncRoles(RoleName::STAFF->value);
                    Staff::create([
                        'position_id' => $data['profile']['position_id'],
                        'name' => trim($user->name),
                        'email' => trim($user->email),
                        'phone' => isset($data['profile']['phone']) ? trim($data['profile']['phone']) : null,
                        'user_id' => $user->id,
                        'is_active' => true,
                    ]);
                } else {
                    $user->syncRoles(RoleName::STAFF->value);
                }
            } else {
                $this->enrollAsOperational($user, $role);
            }

            $this->updateProfile($user, $data['profile'] ?? []);

            return $user->fresh();
        });
    }

    /**
     * Create a user and assign its role in one transaction.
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
                if (! empty($data['staff_id'])) {
                    $this->enrollAsStaff($user, $data['staff_id']);
                    if (! empty($data['position_id'])) {
                        $user->staff?->update(['position_id' => $data['position_id']]);
                    }
                } elseif (! empty($data['position_id'])) {
                    $user->syncRoles(RoleName::STAFF->value);
                    Staff::create([
                        'position_id' => $data['position_id'],
                        'name' => trim($data['name']),
                        'email' => trim($data['email']),
                        'phone' => isset($data['phone']) ? trim($data['phone']) : null,
                        'user_id' => $user->id,
                        'is_active' => true,
                    ]);
                } else {
                    $user->syncRoles(RoleName::STAFF->value);
                }
            } else {
                $user->syncRoles($data['role']);
            }

            return $user->fresh();
        });
    }

    /**
     * Sync ordinary personal fields onto the user's linked profile.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data = []): User
    {
        return DB::transaction(function () use ($user, $data) {
            $user->loadMissing(['staff', 'visitor']);

            if ($user->staff) {
                $staffAttributes = array_intersect_key($data, array_flip([
                    'name', 'phone', 'position_id',
                ]));
                if (! isset($staffAttributes['name'])) {
                    $staffAttributes['name'] = $user->name;
                }
                $cleanStaffAttributes = array_filter($staffAttributes, fn ($v) => $v !== null);

                if (! empty($cleanStaffAttributes)) {
                    $user->staff->update($cleanStaffAttributes);
                }
            }

            if ($user->visitor) {
                $attributes = array_intersect_key($data, array_flip([
                    'name', 'phone', 'address', 'institution_name', 'gender',
                ]));
                if (! isset($attributes['name'])) {
                    $attributes['name'] = $user->name;
                }
                $attributes['user_id'] = $user->id;
                $user->visitor->update($attributes);
            }

            return $user->fresh();
        });
    }

    private function isUniqueViolation(QueryException $e): bool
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
