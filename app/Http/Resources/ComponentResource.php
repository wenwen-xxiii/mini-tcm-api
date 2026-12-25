<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComponentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'route' => $this->route,
            'description' => $this->description,
            'test_cases_count' => $this->whenCounted('testCases'),
            'test_runs_count' => $this->whenCounted('testRuns'),
            'test_cases' => TestCaseResource::collection($this->whenLoaded('testCases')),
            'test_runs' => TestRunResource::collection($this->whenLoaded('testRuns')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
