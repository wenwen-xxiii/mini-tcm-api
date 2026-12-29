<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GitSyncRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'component_id' => $this->component_id,
            'test_case_id' => $this->test_case_id,
            'proposal_id' => $this->proposal_id,
            'approved_by' => $this->approved_by,
            'repo_name' => $this->repo_name,
            'branch_name' => $this->branch_name,
            'commit_sha' => $this->commit_sha,
            'pr_number' => $this->pr_number,
            'pr_url' => $this->pr_url,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
