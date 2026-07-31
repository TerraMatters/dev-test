<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;

class TagController extends Controller
{
    public function index(): JsonResponse
    {
        // Recompute each tag's count live, excluding archived bookmarks,
        // so the sidebar stays correct the moment something is archived.
        $tags = Tag::query()
            ->select(['id', 'name', 'slug'])
            ->withCount(['bookmarks as bookmarks_count' => fn ($q) => $q->whereNull('archived_at')])
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => TagResource::collection($tags),
        ]);
    }
}
