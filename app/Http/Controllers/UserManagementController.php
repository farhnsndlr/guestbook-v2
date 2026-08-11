<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use App\Services\UserEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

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

        $query = User::query()->with(['staff:id,user_id,name,email', 'visitor:id,user_id,name']);

        if (! empty($filters['search'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('name', 'like', "%{$filters['search']}%")
                    ->orWhere('email', 'like', "%{$filters['search']}%");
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
                'manage' => $request->user()?->can('update', User::class) ?? false,
            ],
            'layout_variant' => $request->user()?->hasRole('Staff') ? 'staff' : 'admin',
        ]);
    }

    /**
     * Administrator-only user management detail.
     */
    public function show(Request $request, User $user): Response
    {
        $this->authorize('view', $user);

        $user->load(['staff:id,user_id,name,email', 'visitor:id,user_id,name']);

        $staffOptions = Staff::query()
            ->with('position:id,name')
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'email', 'position_id']);

        return Inertia::render('users/show', [
            'user' => $user,
            'current_role' => $this->resolveRole($user),
            'staffOptions' => $staffOptions,
            'roleOptions' => RoleName::values(),
            'can' => [
                'manage' => $request->user()?->can('update', $user) ?? false,
            ],
            'layout_variant' => $request->user()?->hasRole('Staff') ? 'staff' : 'admin',
        ]);
    }

    /**
     * Enroll/change a user's operational role (Staff or Front Office).
     * Administrator is protected: it cannot be assigned via this endpoint and
     * the last Administrator cannot be removed.
     */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'role' => ['required', Rule::in([
                RoleName::STAFF->value,
                RoleName::FRONT_OFFICE->value,
                RoleName::REGISTERED_VISITOR->value,
            ])],
            'staff_id' => ['nullable', 'string', 'exists:staff,id'],
        ]);

        $role = $validated['role'];

        // Prevent removing the last Administrator.
        if ($user->hasRole(RoleName::ADMINISTRATOR->value)) {
            throw ValidationException::withMessages([
                'role' => 'Role Administrator tidak dapat diubah.',
            ]);
        }

        // Staff enrollment requires a Staff profile link.
        if ($role === RoleName::STAFF->value) {
            $staffId = $validated['staff_id'] ?? null;

            if (! $staffId) {
                throw ValidationException::withMessages([
                    'staff_id' => 'Pilih profil pegawai untuk pendaftaran sebagai staff.',
                ]);
            }

            try {
                $this->enrollment->enrollAsStaff($user, $staffId);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['staff_id' => $e->getMessage()]);
            }

            return redirect()->back()->with('success', 'Pengguna terdaftar sebagai Staff.');
        }

        // Front Office / Registered Visitor: no Staff profile required.
        $this->enrollment->enrollAsOperational($user, $role);

        return redirect()->back()->with('success', 'Peran pengguna berhasil diubah.');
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
