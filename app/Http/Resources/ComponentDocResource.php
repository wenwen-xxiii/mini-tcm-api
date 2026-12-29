<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComponentDocResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'component_id' => $this->component_id,
            'version' => $this->version,
            'markdown_content' => $this->markdown_content,
            'frontmatter' => $this->frontmatter,
            'content_hash' => $this->content_hash,
            'generation_status' => $this->generation_status,
            'generation_error' => $this->generation_error,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
