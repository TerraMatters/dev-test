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
     *   ?search=  free text, matches the title or the url
     *   ?tag=     tag slug
     *   ?page=    1-based page number
     */

    /**
    public function index(Request $request): JsonResponse
    {
        $query = Bookmark::query()->with('tags');

        if ($request->filled('search')) {
            $needle = mb_strtolower((string) $request->input('search'));

            $bookmarks = $bookmarks->filter(function (Bookmark $bookmark) use ($needle) {
                return str_contains(mb_strtolower($bookmark->title), $needle)
                    || str_contains(mb_strtolower($bookmark->url), $needle);
            });
        }

        if ($request->filled('tag')) {
            $slug = (string) $request->input('tag');

            $bookmarks = $bookmarks->filter(
                fn (Bookmark $bookmark) => $bookmark->tags->contains('slug', $slug)
            );
        }

        $total = $bookmarks->count();
        $page = max(1, (int) $request->input('page', 1));

        $items = $bookmarks
            ->forPage($page, self::PER_PAGE)
            ->sortByDesc('created_at')
            ->values();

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
    */
    public function index(Request $request): JsonResponse
    {
        // Let the database do the filtering and pagination instead of loading all bookmarks into memory.
        $query = Bookmark::query()->with('tags');

        // Archived bookmarks are hidden from the normal list.
        //can reverse it
        if ($request->boolean('archived')) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if ($request->filled('search')) {
            $needle = (string) $request->input('search');

            // Wrap the OR so it stays isolated from the tag filter.
            $query->where(function ($q) use ($needle) {
                $q->where('title', 'like', "%{$needle}%")
                  ->orWhere('url', 'like', "%{$needle}%");
            });
        }

        if ($request->filled('tag')) {
            $slug = (string) $request->input('tag');

            $query->whereHas('tags', fn ($q) => $q->where('slug', $slug));
        }

        // pinned frist, then newest first. This is the same order as the default sort in the UI.
        $bookmarks = $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => BookmarkResource::collection($bookmarks->items()),
            'meta' => [
                'current_page' => $bookmarks->currentPage(),
                'per_page' => $bookmarks->perPage(),
                'total' => $bookmarks->total(),
                'last_page' => $bookmarks->lastPage(),
            ],
        ]);
    }

    public function archive(Bookmark $bookmark): JsonResponse
    {
        $bookmark->archived_at = now();
        $bookmark->save();

        return response()->json(new BookmarkResource($bookmark->load('tags')));
    }

    public function unarchive(Bookmark $bookmark): JsonResponse
    {
        $bookmark->archived_at = null;
        $bookmark->save();

        return response()->json(new BookmarkResource($bookmark->load('tags')));
    }
}
