<?php

namespace App\Http\Resources;

use App\Services\ArtifactStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TestArtifactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'test_run_id' => $this->test_run_id,
            'test_run_result_id' => $this->test_run_result_id,
            'type' => $this->type,
            'storage_disk' => $this->storage_disk,
            'storage_key' => $this->storage_key,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'signed_url' => app(ArtifactStorageService::class)->signedUrl($this->resource),
            'created_at' => $this->created_at,
        ];
    }
}
