<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;

class TestRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $results = $this->relationLoaded('results')
            ? TestRunResultResource::collection($this->results)
            : Cache::get("test_run:{$this->id}:results", []);

        return [
            'id' => $this->id,
            'component_id' => $this->component_id,
            'component_name' => $this->whenLoaded('component', fn () => $this->component?->name),
            'suite_name' => $this->suite_name,
            'browsers' => $this->browsers ?? ['chromium'],
            'trigger_source' => $this->trigger_source ?? 'manual',
            'target_url' => $this->target_url,
            'triggered_by' => $this->triggered_by,
            'status' => $this->status,
            'passed_count' => $this->passed_count,
            'failed_count' => $this->failed_count,
            'flaky_count' => $this->flaky_count ?? 0,
            'error_summary' => $this->error_summary,
            'results' => $results,
            'artifacts' => TestArtifactResource::collection($this->whenLoaded('artifacts')),
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
