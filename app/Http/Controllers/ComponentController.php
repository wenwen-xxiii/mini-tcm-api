<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreComponentRequest;
use App\Http\Requests\UpdateComponentRequest;
use App\Http\Resources\ComponentResource;
use App\Models\Component;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ComponentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search', ''));
        $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $components = Component::with([
            'currentDoc',
            'testCases:id,component_id,status,approved_at',
            'testRuns' => fn ($query) => $query->latest()->limit(1),
        ])
            ->withCount([
                'testCases',
                'testCases as approved_test_cases_count' => fn ($q) => $q->where('status', 'approved'),
                'proposals as pending_proposals_count' => fn ($q) => $q->where('status', 'pending_review'),
                'testRuns',
            ])
            ->when($search !== '', fn ($query) => $query->where(function ($q) use ($search, $likeOperator) {
                $q->where('name', $likeOperator, "%{$search}%")
                    ->orWhere('route', $likeOperator, "%{$search}%");
            }))
            ->latest()
            ->paginate(15);

        return ComponentResource::collection($components);
    }

    public function store(StoreComponentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()?->id;

        $component = Component::create($data);

        return (new ComponentResource($component))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Component $component): ComponentResource
    {
        $component->load([
            'currentDoc',
            'docs',
            'testCases',
            'proposals' => fn ($query) => $query->with(['targetTestCase', 'gitSyncRecords'])->latest(),
            'gitSyncRecords' => fn ($query) => $query->latest()->limit(10),
            'testRuns' => fn ($query) => $query->latest()->limit(20),
        ]);

        return new ComponentResource($component);
    }

    public function update(UpdateComponentRequest $request, Component $component): ComponentResource
    {
        $component->update($request->validated());

        return new ComponentResource($component);
    }

    public function destroy(Component $component): Response
    {
        $component->delete();

        return response()->noContent();
    }
}
