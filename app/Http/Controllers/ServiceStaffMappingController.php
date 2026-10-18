<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceStaffMappingController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize(PermissionName::SERVICES_STAFF_MAP->value);
        $filters = $request->validate([
            'service_id' => ['nullable', 'uuid', 'exists:services,id'],
            'team_id' => ['nullable', 'uuid', 'exists:teams,id'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $services = Service::query()->active()->orderBy('name')->get(['id', 'name']);
        $selected = $services->firstWhere('id', $filters['service_id'] ?? null) ?? $services->first();
        $service = $selected ? Service::query()->with('activeTeams:id')->findOrFail($selected->id) : null;
        $ownerIds = $service?->activeTeams->modelKeys() ?? [];
        $staff = Staff::query()->with(['user:id,email', 'activeTeams:id,name', 'services' => fn ($query) => $query->whereKey($service?->id)])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $query) => $query->where('email', 'like', "%{$search}%"))))
            ->when($filters['team_id'] ?? null, fn (Builder $query, string $id) => $query->whereHas('activeTeams', fn (Builder $query) => $query->whereKey($id)))
            ->orderBy('name')->paginate(20)->withQueryString()
            ->through(function (Staff $staff) use ($service, $ownerIds): array {
                $email = $staff->resolveEmail();
                $reason = match (true) {
                    $service === null => 'Tidak ada layanan aktif.',
                    ! $staff->is_active => 'Pegawai nonaktif.',
                    $email === null => 'Email efektif kosong atau tidak valid.',
                    $staff->activeTeams->count() !== 1 => 'Pegawai wajib memiliki tepat satu tim aktif.',
                    ! in_array($staff->activeTeams->sole()->id, $ownerIds, true) => 'Tim pegawai bukan pengampu layanan.',
                    default => null,
                };

                return [
                    'id' => $staff->id, 'name' => $staff->name, 'email' => $email,
                    'has_user' => $staff->user_id !== null,
                    'teams' => $staff->activeTeams->map->only(['id', 'name'])->values(),
                    'mapped' => $staff->services->isNotEmpty(), 'unavailable_reason' => $reason,
                ];
            });

        return Inertia::render('service-staff-mapping/index', [
            'services' => $services, 'selectedServiceId' => $service?->id,
            'teams' => Team::query()->active()->orderBy('name')->get(['id', 'name']),
            'staff' => $staff, 'filters' => ['search' => $filters['search'] ?? '', 'team_id' => $filters['team_id'] ?? ''],
        ]);
    }
}
