<?php

namespace App\Http\Controllers;

use App\Http\Resources\TestEnvironmentResource;
use App\Models\TestEnvironment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class TestEnvironmentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $environments = TestEnvironment::orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return TestEnvironmentResource::collection($environments);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'target_url' => ['required', 'url', 'max:500'],
            'e2e_test_user_email' => ['nullable', 'email', 'max:255'],
            'e2e_test_user_password' => ['nullable', 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $environment = DB::transaction(function () use ($validated, $request) {
            $isDefault = (bool) ($validated['is_default'] ?? false);
            if ($isDefault || TestEnvironment::count() === 0) {
                TestEnvironment::query()->update(['is_default' => false]);
                $isDefault = true;
            }

            return TestEnvironment::create([
                'name' => trim($validated['name']),
                'target_url' => trim($validated['target_url']),
                'e2e_test_user_email' => ! empty($validated['e2e_test_user_email']) ? trim($validated['e2e_test_user_email']) : null,
                'e2e_test_user_password' => ! empty($validated['e2e_test_user_password']) ? $validated['e2e_test_user_password'] : null,
                'is_default' => $isDefault,
                'created_by' => $request->user()?->id,
            ]);
        });

        return (new TestEnvironmentResource($environment))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, TestEnvironment $environment): TestEnvironmentResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'target_url' => ['sometimes', 'required', 'url', 'max:500'],
            'e2e_test_user_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'e2e_test_user_password' => ['sometimes', 'nullable', 'string', 'max:255'],
            'clear_password' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($environment, $validated) {
            if (! empty($validated['is_default'])) {
                TestEnvironment::where('id', '!=', $environment->id)->update(['is_default' => false]);
            }

            $updates = [];
            if (array_key_exists('name', $validated)) {
                $updates['name'] = trim($validated['name']);
            }
            if (array_key_exists('target_url', $validated)) {
                $updates['target_url'] = trim($validated['target_url']);
            }
            if (array_key_exists('e2e_test_user_email', $validated)) {
                $updates['e2e_test_user_email'] = ! empty($validated['e2e_test_user_email'])
                    ? trim($validated['e2e_test_user_email'])
                    : null;
            }
            if (! empty($validated['clear_password'])) {
                $updates['e2e_test_user_password'] = null;
            } elseif (! empty($validated['e2e_test_user_password'])) {
                $updates['e2e_test_user_password'] = $validated['e2e_test_user_password'];
            }
            if (array_key_exists('is_default', $validated)) {
                $updates['is_default'] = (bool) $validated['is_default'];
            }

            $environment->update($updates);
        });

        return new TestEnvironmentResource($environment->fresh());
    }

    public function destroy(TestEnvironment $environment): Response
    {
        $wasDefault = $environment->is_default;
        $environment->delete();

        if ($wasDefault) {
            $next = TestEnvironment::orderBy('name')->first();
            $next?->update(['is_default' => true]);
        }

        return response()->noContent();
    }
}
