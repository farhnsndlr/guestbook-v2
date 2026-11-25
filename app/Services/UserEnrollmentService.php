<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class UserEnrollmentService
{
    public function __construct(
        private readonly TeamManagementService $teamManagement,
    ) {}

    /**
     * Enroll a user as a Staff-backed role (Staff or Sekretaris Pimpinan),
     * linking them to an existing Staff profile in a single transaction.
     *
     * @throws \InvalidArgumentException when the profile is missing or already linked.
     */
    public function enrollAsStaff(
        User $user,
        string $staffId,
        string $role = RoleName::STAFF->value,
    ): User {
        try {
            return DB::transaction(function () use ($user, $staffId, $role) {
                $staff = Staff::find($staffId);

                if (! $staff) {
                    throw new \InvalidArgumentException('Profil pegawai tidak ditemukan.');
                }

                if ($staff->user_id !== null && $staff->user_id !== $user->id) {
                    throw new \InvalidArgumentException('Profil pegawai ini sudah terhubung dengan akun lain.');
                }

                $user->syncRoles($role);
                $staff->update([
                    'user_id' => $user->id,
                    'name' => $user->name,
                ]);

                if ($role === RoleName::LEADERSHIP_SECRETARY->value) {
                    $this->ensureLeadershipSecretaryMembership($staff);
                }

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

            if (in_array($role, [RoleName::STAFF->value, RoleName::LEADERSHIP_SECRETARY->value], true)) {
                $this->syncStaffEnrollment($user, $role, [
                    'staff_id' => $data['staff_id'] ?? null,
                    'position_id' => $data['profile']['position_id'] ?? null,
                    'phone' => $data['profile']['phone'] ?? null,
                ]);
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

            if (in_array($data['role'], [RoleName::STAFF->value, RoleName::LEADERSHIP_SECRETARY->value], true)) {
                $this->syncStaffEnrollment($user, $data['role'], [
                    'staff_id' => $data['staff_id'] ?? null,
                    'position_id' => $data['position_id'] ?? null,
                    'phone' => $data['phone'] ?? null,
                ]);
            } else {
                $user->syncRoles($data['role']);
            }

            return $user->fresh();
        });
    }

    /**
     * Ensure existing Sekretaris Pimpinan user accounts have a linked Staff profile
     * and an active membership in the SEKPRI team without duplicating records.
     *
     * @return array{processed: int, staff_linked: int, memberships_synced: int}
     */
    public function reconcileLeadershipSecretaries(): array
    {
        $users = User::role(RoleName::LEADERSHIP_SECRETARY->value)
            ->with('staff')
            ->get();
        $staffLinked = 0;
        $membershipsSynced = 0;

        foreach ($users as $user) {
            DB::transaction(function () use ($user, &$staffLinked, &$membershipsSynced): void {
                $user->loadMissing('staff');
                $hadStaff = $user->staff !== null;
                $staff = $this->syncStaffEnrollment($user, RoleName::LEADERSHIP_SECRETARY->value, []);

                if (! $hadStaff && $staff !== null) {
                    $staffLinked++;
                }

                if ($staff !== null && $staff->activeTeams()->where('code', 'SEKPRI')->exists()) {
                    $membershipsSynced++;
                }
            });
        }

        return [
            'processed' => $users->count(),
            'staff_linked' => $staffLinked,
            'memberships_synced' => $membershipsSynced,
        ];
    }

    /**
     * Synchronize role assignment, Staff linking/creation, and SEKPRI membership.
     *
     * @param  array{staff_id?: string|null, position_id?: string|null, phone?: string|null}  $staffData
     */
    private function syncStaffEnrollment(User $user, string $role, array $staffData): ?Staff
    {
        $staffId = ! empty($staffData['staff_id']) ? (string) $staffData['staff_id'] : null;
        $positionId = ! empty($staffData['position_id']) ? (string) $staffData['position_id'] : null;
        $staff = null;

        if ($staffId !== null) {
            $this->enrollAsStaff($user, $staffId, $role);
            $staff = $user->fresh('staff')?->staff;

            if ($staff && $positionId !== null) {
                $staff->update(['position_id' => $positionId]);
            }

            return $staff?->fresh();
        }

        $user->loadMissing('staff');
        $existingStaff = $user->staff;

        if ($existingStaff === null && $role === RoleName::LEADERSHIP_SECRETARY->value) {
            $normalizedEmail = mb_strtolower(trim($user->email));
            $existingStaff = Staff::query()
                ->whereNull('user_id')
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->first();
        }

        if ($existingStaff !== null) {
            $user->syncRoles($role);
            $updates = [
                'user_id' => $user->id,
                'name' => trim($user->name),
            ];

            if ($positionId !== null) {
                $updates['position_id'] = $positionId;
            }

            $existingStaff->update($updates);
            $staff = $existingStaff->fresh();
        } elseif ($positionId !== null || $role === RoleName::LEADERSHIP_SECRETARY->value) {
            $user->syncRoles($role);
            $resolvedPositionId = $positionId;

            if ($resolvedPositionId === null && $role === RoleName::LEADERSHIP_SECRETARY->value) {
                $resolvedPositionId = Position::query()->where('name', 'Sekretaris Pimpinan')->value('id');
            }

            $staff = Staff::create([
                'position_id' => $resolvedPositionId,
                'name' => trim($user->name),
                'email' => trim($user->email),
                'phone' => isset($staffData['phone']) && trim((string) $staffData['phone']) !== ''
                    ? trim((string) $staffData['phone'])
                    : null,
                'user_id' => $user->id,
                'is_active' => true,
            ]);
        } else {
            $user->syncRoles($role);
        }

        if ($role === RoleName::LEADERSHIP_SECRETARY->value && $staff !== null) {
            $this->ensureLeadershipSecretaryMembership($staff);
        }

        return $staff?->fresh();
    }

    /**
     * Guarantee a Sekretaris Pimpinan staff profile holds default position (when empty)
     * and an active membership on the SEKPRI team.
     */
    private function ensureLeadershipSecretaryMembership(Staff $staff): void
    {
        if ($staff->position_id === null) {
            $sekpriPositionId = Position::query()->where('name', 'Sekretaris Pimpinan')->value('id');
            if ($sekpriPositionId !== null) {
                $staff->update(['position_id' => $sekpriPositionId]);
            }
        }

        $sekpriTeam = Team::query()->where('code', 'SEKPRI')->first();
        if ($sekpriTeam !== null && $sekpriTeam->is_active && $staff->is_active && ! $staff->trashed()) {
            $this->teamManagement->addMember($sekpriTeam, $staff);
        }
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
            $user->loadMissing('staff');

            if ($user->staff) {
                $user->staff->update(['user_id' => null]);
            }

            return $user->fresh();
        });
    }
}
