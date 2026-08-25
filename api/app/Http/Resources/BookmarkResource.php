<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookmarkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'domain' => $this->domain,
            'description' => $this->description,
            'is_pinned' => (bool) $this->is_pinned,
            'archived_at' => $this->archived_at?->toIso8601String(), // (newly added) Return null if archived_at is null, otherwise return the ISO 8601 string representation of the timestamp
            'created_at' => $this->created_at?->toIso8601String(),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
        ];
    }
}
