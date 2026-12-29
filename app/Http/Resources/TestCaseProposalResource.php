<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TestCaseProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'component_id' => $this->component_id,
            'component_name' => $this->whenLoaded('component', fn () => $this->component?->name),
            'component_route' => $this->whenLoaded('component', fn () => $this->component?->route),
            'component_doc_id' => $this->component_doc_id,
            'target_test_case_id' => $this->target_test_case_id,
            'target_test_case' => new TestCaseResource($this->whenLoaded('targetTestCase')),
            'ai_provider' => $this->ai_provider,
            'ai_model' => $this->ai_model,
            'proposed_title' => $this->proposed_title,
            'proposed_steps' => $this->proposed_steps,
            'proposed_expected_result' => $this->proposed_expected_result,
            'proposed_script' => $this->proposed_script,
            'status' => $this->status,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
            'version' => $this->version,
            'git_sync_records' => GitSyncRecordResource::collection($this->whenLoaded('gitSyncRecords')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
