<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Exports\ServiceMonitoringExport;
use App\Http\Requests\ServiceMonitoringRequest;
use App\Models\Service;
use App\Models\Team;
use App\Services\ServiceMonitoringService;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ServiceMonitoringController extends Controller
{
    public function __construct(private ServiceMonitoringService $monitoring) {}

    public function index(ServiceMonitoringRequest $request): Response
    {
        $filters = $this->monitoring->normalizeFilters($request->validated());
        $user = $request->user();

        return Inertia::render('service-monitoring/index', [
            'teams' => Team::query()->active()->orderBy('name')->get(['id', 'name']),
            'summary' => $this->monitoring->summary($filters),
            'services' => $this->monitoring->performance($filters, 5),
            ...$this->monitoring->visualizations($filters),
            'trend' => $this->monitoring->trend($filters),
            'filters' => $filters,
            'layout_variant' => $user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin',
        ]);
    }

    public function export(ServiceMonitoringRequest $request): BinaryFileResponse|HttpResponse
    {
        $filters = $this->monitoring->normalizeFilters($request->validated());
        $serviceName = $filters['service_id']
            ? Service::query()->findOrFail($filters['service_id'])->name
            : 'Semua Layanan';
        $filename = $filters['start_date'] === $filters['end_date']
            ? "Monitoring-Layanan-{$filters['start_date']}.xlsx"
            : "Monitoring-Layanan-{$filters['start_date']}_sampai_{$filters['end_date']}.xlsx";

        return Excel::download(
            new ServiceMonitoringExport(
                $this->monitoring->performanceForExport($filters),
                $this->monitoring->activityDetailsForExport($filters),
                $filters,
                $this->monitoring->summary($filters),
                $serviceName,
            ),
            $filename,
        );
    }

    public function show(ServiceMonitoringRequest $request, Service $service): Response
    {
        $filters = $this->monitoring->normalizeFilters($request->validated());

        return Inertia::render('service-monitoring/show', [
            'teams' => Team::query()->active()->orderBy('name')->get(['id', 'name']),
            'service' => $this->monitoring->detail($service, $filters),
            'filters' => $filters,
            'return_to' => $this->resolveReturnTo($request, $filters),
            'layout_variant' => $request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin',
        ]);
    }

    /** @param array{start_date: string, end_date: string} $filters */
    private function resolveReturnTo(ServiceMonitoringRequest $request, array $filters): string
    {
        $returnTo = $request->validated('return_to');
        $parsed = is_string($returnTo) ? parse_url($returnTo) : false;

        if (is_array($parsed) && empty($parsed['scheme']) && empty($parsed['host']) && ($parsed['path'] ?? '') === '/monitoring-layanan') {
            return $returnTo;
        }

        return route('service-monitoring.index', $filters, false);
    }
}
