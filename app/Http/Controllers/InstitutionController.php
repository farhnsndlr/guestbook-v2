<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInstitutionRequest;
use App\Models\Institution;
use App\Services\InstitutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstitutionController extends Controller
{
    public function __construct(
        protected InstitutionService $institutionService
    ) {}

    /**
     * Search and list registered institutions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = $request->query('q') ?? $request->query('search');
        $institutions = $this->institutionService->search($query, 30);

        return response()->json(
            $institutions->map(fn (Institution $i) => [
                'id' => $i->id,
                'name' => $i->name,
            ])
        );
    }

    /**
     * Store a new institution (requires appropriate authorization).
     */
    public function store(StoreInstitutionRequest $request): JsonResponse
    {
        $this->authorize('create', Institution::class);

        $result = $this->institutionService->createOrFind($request->validated('name'));

        return response()->json([
            'id' => $result['institution']->id,
            'name' => $result['institution']->name,
            'was_created' => $result['was_created'],
            'suggestion' => $result['suggestion'] ? [
                'id' => $result['suggestion']->id,
                'name' => $result['suggestion']->name,
            ] : null,
        ], $result['was_created'] ? 201 : 200);
    }
}
