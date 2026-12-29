<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JiraIssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'test_run_result_id' => $this->test_run_result_id,
            'test_case_id' => $this->test_case_id,
            'jira_key' => $this->jira_key,
            'jira_url' => $this->jira_url,
            'summary' => $this->summary,
            'filing_mode' => $this->filing_mode,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
        ];
    }
}
