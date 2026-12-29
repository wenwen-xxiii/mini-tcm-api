<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TestRunResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'test_run_id' => $this->test_run_id,
            'test_case_id' => $this->test_case_id,
            'browser' => $this->browser,
            'title' => $this->title,
            'status' => $this->status,
            'duration_ms' => $this->duration_ms,
            'failed_step' => $this->failed_step,
            'error_message' => $this->error_message,
            'error_stack' => $this->error_stack,
            'retry_count' => $this->retry_count,
            'artifacts' => TestArtifactResource::collection($this->whenLoaded('artifacts')),
            'jira_issues' => JiraIssueResource::collection($this->whenLoaded('jiraIssues')),
            'created_at' => $this->created_at,
        ];
    }
}
