<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookmarkResource;
use App\Models\Bookmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookmarkController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * Paginated bookmark list.
     *
     * Query string:
     *   ?search=    free text, matches the title or the url
     *   ?tag=       tag slug
     *   ?page=      1-based page number
     *   ?archived=  1 to see archived bookmarks instead of active ones
     */
    public function index(Request $request): JsonResponse
    {
        $query = Bookmark::query();

        if ($request->boolean('archived')) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if ($request->filled('search')) {
            $needle = mb_strtolower((string) $request->input('search'));

            $query->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$needle}%"])
                  ->orWhereRaw('LOWER(url) LIKE ?', ["%{$needle}%"]);
            });
        }

        if ($request->filled('tag')) {
            $slug = (string) $request->input('tag');

            $query->whereHas('tags', fn ($q) => $q->where('slug', $slug));
        }

        $total = $query->count();
        $page = max(1, (int) $request->input('page', 1));

        $items = $query
            ->with('tags')
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->forPage($page, self::PER_PAGE)
            ->get();

        return response()->json([
            'data' => BookmarkResource::collection($items),
            'meta' => [
                'current_page' => $page,
                'per_page' => self::PER_PAGE,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / self::PER_PAGE)),
            ],
        ]);
    }

    public function archive(Bookmark $bookmark): JsonResponse
    {
        $bookmark->archive();

        return response()->json([
            'data' => new BookmarkResource($bookmark->fresh('tags')),
        ]);
    }

    public function unarchive(Bookmark $bookmark): JsonResponse
    {
        $bookmark->unarchive();

        return response()->json([
            'data' => new BookmarkResource($bookmark->fresh('tags')),
        ]);
    }
}