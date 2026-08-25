<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookmarkResource;
use App\Models\Bookmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookmarkController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * Paginated bookmark list.
     *
     * Query string:
     *   ?search=  free text, matches the title or the url
     *   ?tag=     tag slug
     *   ?archived= 1 to show archived bookmarks only
     *   ?page=    1-based page number
     */
    public function index(Request $request): JsonResponse
    {
        $query = Bookmark::query()->with('tags');

        if ($request->filled('search')) {
            $needle = '%'.mb_strtolower((string) $request->input('search')).'%';

            $query->where(function ($builder) use ($needle): void {
                $builder->whereRaw('LOWER(title) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(url) LIKE ?', [$needle]);
            });
        }

        if ($request->filled('tag')) {
            $slug = (string) $request->input('tag');

            $query->whereHas('tags', fn ($builder) => $builder->where('slug', $slug));
        }

        if ($request->boolean('archived')) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        $page = max(1, (int) $request->input('page', 1));
        $paginator = $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return response()->json([
            'data' => BookmarkResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function archive(Bookmark $bookmark): JsonResponse
    {
        if ($bookmark->archived_at !== null) {
            return response()->json([
                'data' => new BookmarkResource($bookmark->load('tags')),
            ]);
        }

        DB::transaction(function () use ($bookmark): void {
            $bookmark->forceFill([
                'archived_at' => now(),
            ])->save();

            $this->shiftTagCounts($bookmark, -1);
        });

        return response()->json([
            'data' => new BookmarkResource($bookmark->fresh()->load('tags')),
        ]);
    }

    public function unarchive(Bookmark $bookmark): JsonResponse
    {
        if ($bookmark->archived_at === null) {
            return response()->json([
                'data' => new BookmarkResource($bookmark->load('tags')),
            ]);
        }

        DB::transaction(function () use ($bookmark): void {
            $bookmark->forceFill([
                'archived_at' => null,
            ])->save();

            $this->shiftTagCounts($bookmark, 1);
        });

        return response()->json([
            'data' => new BookmarkResource($bookmark->fresh()->load('tags')),
        ]);
    }

    private function shiftTagCounts(Bookmark $bookmark, int $direction): void
    {
        $tags = $bookmark->tags()->get();

        foreach ($tags as $tag) {
            if ($direction > 0) {
                $tag->increment('bookmarks_count');

                continue;
            }

            $tag->decrement('bookmarks_count');
        }
    }
}
