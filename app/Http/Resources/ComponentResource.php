<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComponentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currentDoc = $this->whenLoaded('currentDoc');
        $latestRun = $this->relationLoaded('testRuns') ? $this->testRuns->first() : null;

        $approvedCount = isset($this->approved_test_cases_count)
            ? (int) $this->approved_test_cases_count
            : ($this->relationLoaded('testCases')
                ? $this->testCases->where('status', 'approved')->count()
                : null);

        $isOutdated = false;
        if ($this->relationLoaded('currentDoc') && $this->currentDoc) {
            if ($approvedCount === 0) {
                $isOutdated = true;
            } elseif ($this->relationLoaded('testCases')) {
                $latestApprovedAt = $this->testCases
                    ->where('status', 'approved')
                    ->max('approved_at');
                if (! $latestApprovedAt || $this->currentDoc->created_at->gt($latestApprovedAt)) {
                    $isOutdated = true;
                }
            }
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'route' => $this->route,
            'description' => $this->description,
            'auto_file_jira' => (bool) $this->auto_file_jira,
            'current_doc_id' => $this->current_doc_id,
            'current_doc' => new ComponentDocResource($currentDoc),
            'has_doc' => $this->current_doc_id !== null,
            'is_outdated' => $isOutdated,
            'test_cases_count' => $this->whenCounted('testCases'),
            'approved_test_cases_count' => $approvedCount,
            'pending_proposals_count' => $this->whenCounted('proposals'),
            'test_runs_count' => $this->whenCounted('testRuns'),
            'last_run_status' => $latestRun?->status,
            'docs' => ComponentDocResource::collection($this->whenLoaded('docs')),
            'test_cases' => TestCaseResource::collection($this->whenLoaded('testCases')),
            'proposals' => TestCaseProposalResource::collection($this->whenLoaded('proposals')),
            'git_sync_records' => GitSyncRecordResource::collection($this->whenLoaded('gitSyncRecords')),
            'test_runs' => TestRunResource::collection($this->whenLoaded('testRuns')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
