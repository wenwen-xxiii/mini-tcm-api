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

class ComponentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search', ''));

        $components = Component::withCount(['testCases', 'testRuns'])
            ->when($search !== '', fn ($query) => $query->where('name', 'ilike', "%{$search}%"))
            ->latest()
            ->paginate(10);

        return ComponentResource::collection($components);
    }

    public function store(StoreComponentRequest $request): JsonResponse
    {
        $component = Component::create($request->validated());

        return (new ComponentResource($component))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Component $component): ComponentResource
    {
        $component->load([
            'testCases',
            'testRuns' => fn ($query) => $query->latest(),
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
