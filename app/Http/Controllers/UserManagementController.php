<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamManagementService;
use App\Services\UserEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

class UserManagementController extends Controller
{
    public function __construct(
        protected UserEnrollmentService $enrollment,
    ) {}

    /**
     * Administrator-only user directory.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $filters = $request->only(['search', 'role', 'status']);

        $query = User::query()->with([
            'staff:id,user_id,name,email,position_id',
            'staff.position:id,name',
            'visitor:id,user_id,name',
        ]);

        if (! empty($filters['search'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('name', 'like', "%{$filters['search']}%")
                    ->orWhere('email', 'like', "%{$filters['search']}%")
                    ->orWhereHas('staff', function ($sq) use ($filters) {
                        $sq->where('name', 'like', "%{$filters['search']}%")
                            ->orWhere('email', 'like', "%{$filters['search']}%");
                    })
                    ->orWhereHas('visitor', function ($vq) use ($filters) {
                        $vq->where('name', 'like', "%{$filters['search']}%")
                            ->orWhere('email', 'like', "%{$filters['search']}%");
                    });
            });
        }

        if (! empty($filters['role']) && in_array($filters['role'], RoleName::values(), true)) {
            $query->role($filters['role']);
        }

        if (! empty($filters['status']) && in_array($filters['status'], ['verified', 'unverified'], true)) {
            $filters['status'] === 'verified'
                ? $query->whereNotNull('email_verified_at')
                : $query->whereNull('email_verified_at');
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        // Resolve each user's current role label for display.
        $users->getCollection()->transform(function (User $user) {
            $user->setAttribute('current_role', $this->resolveRole($user));

            return $user;
        });

        return Inertia::render('users/index', [
            'users' => $users,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'role' => $filters['role'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'roleOptions' => RoleName::values(),
            'can' => [
                'create' => $request->user()?->can('create', User::class) ?? false,
                'update' => $request->user()?->can('update', User::class) ?? false,
                'delete' => $request->user()?->can('delete', User::class) ?? false,
                'manage' => $request->user()?->can('update', User::class) ?? false,
            ],
            'layout_variant' => $request->user()?->hasRole('Staff') ? 'staff' : 'admin',
        ]);
    }

    /**
     * Administrator-only new-user form.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', User::class);

        $staffOptions = Staff::query()
            ->with('position:id,name')
            ->whereNull('user_id')
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'email', 'position_id']);

        return Inertia::render('users/create', [
            'staffOptions' => $staffOptions,
            'positions' => Position::active()->orderBy('name')->get(['id', 'name']),
            'roleOptions' => RoleName::values(),
            'layout_variant' => $request->user()?->hasRole('Staff') ? 'staff' : 'admin',
        ]);
    }

    /**
     * Administrator-only new-user creation. Account, role, and (for Staff) the
     * profile link commit atomically; a failure leaves no partial account.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $user = $this->enrollment->createUser([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => $validated['role'],
                'staff_id' => $validated['staff_id'] ?? null,
                'position_id' => $validated['position_id'] ?? null,
                'phone' => $validated['phone'] ?? null,
            ]);
        } catch (\InvalidArgumentException $e) {
            // Unique-constraint race: another request linked the profile between
            // validation and the transaction. Surface the same friendly error.
            throw ValidationException::withMessages(['staff_id' => $e->getMessage()]);
        }

        return redirect()->route('users.show', $user)->with('success', 'Pengguna berhasil dibuat.');
    }

    /**
     * Administrator-only user management detail.
     */
    public function show(Request $request, User $user): Response
    {
        $this->authorize('view', $user);

        $user->load([
            'staff:id,user_id,name,email,phone,position_id',
            'staff.position:id,name',
            'staff.activeTeams:id,code,name',
            'visitor:id,user_id,name',
        ]);

        return Inertia::render('users/show', [
            'user' => $user,
            'current_role' => $this->resolveRole($user),
            'roleOptions' => RoleName::values(),
            'availableTeams' => Team::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
            'can' => [
                'update' => $request->user()?->can('update', $user) ?? false,
                'delete' => $request->user()?->can('delete', $user) ?? false,
                'manage' => $request->user()?->can('update', $user) ?? false,
                'visitor_edit' => $request->user()?->can('update', $user->visitor) ?? false,
            ],
            'layout_variant' => $request->user()?->hasRole('Staff') ? 'staff' : 'admin',
        ]);
    }

    /**
     * Administrator-only user edit form.
     */
    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        $user->load([
            'staff:id,user_id,name,email,phone,position_id',
            'staff.position:id,name',
            'visitor:id,user_id,name,phone,email,address,institution_name,gender',
        ]);

        $staffOptions = Staff::query()
            ->with('position:id,name')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'email', 'position_id']);

        return Inertia::render('users/edit', [
            'user' => $user,
            'current_role' => $this->resolveRole($user),
            'staffOptions' => $staffOptions,
            'positions' => Position::active()->orderBy('name')->get(['id', 'name']),
            'roleOptions' => RoleName::values(),
            'layout_variant' => $request->user()?->hasRole('Staff') ? 'staff' : 'admin',
        ]);
    }

    /**
     * Administrator-only user account update. Role/Staff enrollment changes
     * are delegated to UserEnrollmentService so the existing transaction and
     * duplicate-Staff protections stay the single source of truth.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();

        // Prevent removing an Administrator role.
        if ($user->hasRole(RoleName::ADMINISTRATOR->value)) {
            throw ValidationException::withMessages([
                'role' => 'Role Administrator tidak dapat diubah.',
            ]);
        }

        try {
            $this->enrollment->updateUser($user, [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'] ?? null,
                'role' => $validated['role'],
                'staff_id' => in_array($validated['role'], [RoleName::STAFF->value, RoleName::LEADERSHIP_SECRETARY->value], true)
                    ? ($validated['staff_id'] ?? null)
                    : null,
                'profile' => [
                    'name' => $validated['name'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'position_id' => $validated['position_id'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'institution_name' => $validated['institution_name'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['staff_id' => $e->getMessage()]);
        }

        return redirect()->route('users.show', $user)->with('success', 'Data pengguna berhasil diperbarui.');
    }

    /**
     * Change a user's operational role (Staff, Front Office, or Registered Visitor).
     * Administrator is protected: it cannot be assigned via this endpoint and
     * an Administrator user's role cannot be changed directly here.
     */
    public function updateRole(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_unless(
            $request->user()?->hasRole(RoleName::ADMINISTRATOR->value)
            || ($request->user()?->hasPermissionTo(PermissionName::ROLES_MANAGE->value) ?? false),
            403
        );

        $this->authorize('update', $user);

        $validated = $request->validate([
            'role' => ['required', Rule::in([
                RoleName::STAFF->value,
                RoleName::FRONT_OFFICE->value,
                RoleName::REGISTERED_VISITOR->value,
                RoleName::LEADERSHIP_SECRETARY->value,
            ])],
        ]);

        $role = $validated['role'];

        // Prevent removing an Administrator role.
        if ($user->hasRole(RoleName::ADMINISTRATOR->value)) {
            throw ValidationException::withMessages([
                'role' => 'Role Administrator tidak dapat diubah.',
            ]);
        }

        $requiresTeamAssignment = false;
        $staffId = null;
        $staffName = null;

        try {
            DB::transaction(function () use ($user, $role, &$requiresTeamAssignment, &$staffId, &$staffName) {
                $hasAdmin = $user->hasRole(RoleName::ADMINISTRATOR->value);
                $newRoles = $hasAdmin ? [RoleName::ADMINISTRATOR->value, $role] : [$role];
                $user->syncRoles($newRoles);

                // Provision/link Staff profile for Staff and Leadership Secretary roles
                if (in_array($role, [RoleName::STAFF->value, RoleName::LEADERSHIP_SECRETARY->value], true)) {
                    $normalizedEmail = mb_strtolower(trim($user->email));
                    $staff = Staff::where('user_id', $user->id)->first()
                        ?? Staff::whereNull('user_id')
                            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                            ->first();

                    $defaultSecretaryPositionId = $role === RoleName::LEADERSHIP_SECRETARY->value
                        ? Position::where('name', 'Sekretaris Pimpinan')->value('id')
                        : null;

                    if (! $staff) {
                        $staff = Staff::create([
                            'user_id' => $user->id,
                            'position_id' => $defaultSecretaryPositionId,
                            'name' => trim($user->name),
                            'email' => trim($user->email),
                            'is_active' => true,
                        ]);
                    } elseif ($staff->user_id === null) {
                        $staff->update([
                            'user_id' => $user->id,
                            'name' => trim($user->name),
                            'email' => trim($user->email),
                            'position_id' => $staff->position_id ?? $defaultSecretaryPositionId,
                        ]);
                    } elseif ($role === RoleName::LEADERSHIP_SECRETARY->value && $staff->position_id === null && $defaultSecretaryPositionId !== null) {
                        $staff->update(['position_id' => $defaultSecretaryPositionId]);
                    }

                    if ($role === RoleName::LEADERSHIP_SECRETARY->value) {
                        $sekpriTeam = Team::where('code', 'SEKPRI')->first();
                        if ($sekpriTeam && $sekpriTeam->is_active && $staff->is_active && ! $staff->trashed()) {
                            app(TeamManagementService::class)->addMember($sekpriTeam, $staff);
                        }
                    }

                    $staffId = $staff->id;
                    $staffName = $staff->name;

                    if ($staff->activeTeams()->count() === 0) {
                        $requiresTeamAssignment = true;
                    }
                }
            });
        } catch (RoleDoesNotExist $e) {
            throw ValidationException::withMessages([
                'role' => "Peran '{$role}' belum terdaftar pada sistem. Hubungi administrator untuk menjalankan sinkronisasi peran.",
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Peran pengguna berhasil diubah.',
                'requires_team_assignment' => $requiresTeamAssignment,
                'staff_id' => $staffId,
                'staff_name' => $staffName,
            ]);
        }

        if ($requiresTeamAssignment) {
            return redirect()->back()
                ->with('success', 'Peran pengguna berhasil diubah ke Pegawai.')
                ->with('requires_team_assignment', true)
                ->with('provisioned_staff_id', $staffId)
                ->with('provisioned_staff_name', $staffName);
        }

        return redirect()->back()->with('success', 'Peran pengguna berhasil diubah.');
    }

    /**
     * Administrator-only user account deletion.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        if ($request->user()?->id === $user->id) {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->hasRole(RoleName::ADMINISTRATOR->value) && User::role(RoleName::ADMINISTRATOR->value)->count() <= 1) {
            return redirect()->back()->with('error', 'Tidak dapat menghapus Administrator terakhir.');
        }

        DB::transaction(function () use ($user) {
            if ($user->staff) {
                $user->staff->update(['user_id' => null]);
            }

            if ($user->visitor) {
                $user->visitor->update(['user_id' => null]);
            }

            $user->syncRoles([]);
            $user->delete();
        });

        return redirect()->route('users.index')->with('success', 'Pengguna berhasil dihapus.');
    }

    /**
     * Resolve the user's single operational role for display. Users should
     * hold exactly one role; fall back to Registered Visitor.
     */
    private function resolveRole(User $user): string
    {
        foreach (RoleName::cases() as $role) {
            if ($user->hasRole($role->value)) {
                return $role->value;
            }
        }

        return RoleName::REGISTERED_VISITOR->value;
    }
}
