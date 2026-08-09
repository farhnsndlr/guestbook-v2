<?php

namespace App\Http\Controllers;

use App\Http\Requests\Visitor\StoreVisitorRequest;
use App\Http\Requests\Visitor\UpdateVisitorRequest;
use App\Models\Visitor;
use App\Services\VisitorManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VisitorController extends Controller
{
    public function __construct(
        protected VisitorManagementService $visitorService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Visitor::class);

        $filters = $request->only(['search', 'sort_by', 'sort_direction', 'is_active']);
        $visitors = $this->visitorService->list($filters, 10);

        return Inertia::render('visitors/index', [
            'visitors' => $visitors,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Visitor::class) ?? false,
                'update' => $request->user()?->can('update', Visitor::class) ?? false,
                'delete' => $request->user()?->can('delete', Visitor::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Visitor::class);

        return Inertia::render('visitors/create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreVisitorRequest $request): RedirectResponse
    {
        $this->visitorService->create($request->validated());

        return redirect()
            ->route('visitors.index')
            ->with('success', 'Pengunjung berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Visitor $visitor): Response
    {
        $this->authorize('view', $visitor);

        $visitor->load(['user']);

        return Inertia::render('visitors/show', [
            'visitor' => $visitor,
            'can' => [
                'update' => $request->user()?->can('update', $visitor) ?? false,
                'delete' => $request->user()?->can('delete', $visitor) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Visitor $visitor): Response
    {
        $this->authorize('update', $visitor);

        return Inertia::render('visitors/edit', [
            'visitor' => $visitor,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateVisitorRequest $request, Visitor $visitor): RedirectResponse
    {
        $this->visitorService->update($visitor, $request->validated());

        return redirect()
            ->route('visitors.index')
            ->with('success', 'Pengunjung berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->authorize('delete', $visitor);

        try {
            $this->visitorService->delete($visitor);
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('visitors.index')
            ->with('success', 'Pengunjung berhasil dihapus.');
    }
}
