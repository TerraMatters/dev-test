# Decisions

## 1. The bookmark list

What was actually wrong with it, and what did you change?

> It loaded all ~25k bookmarks into memory with `->get()`, filtered/sorted in PHP,
> and paginated before sorting, so ordering was wrong across pages, pinned items
> were ignored, and PHP ran out of memory (500). Rewrote `index()` to push search,
> tag filtering, ordering and pagination down to SQL. Order by `is_pinned DESC` then
> `created_at DESC` before paginating. Search `OR` wrapped in a nested `where()` so it
> combines correctly with the tag filter. Added a composite index on
> `(is_pinned, created_at)`.

Was there anything you noticed but deliberately did not fix? Why?

> Search uses `LIKE %term%`, which can't use an index (leading wildcard). A full-text
> index is the proper fix but felt out of scope for 60 min. Also fixed a seeder bug
> (pivot rows inserted before their bookmarks => FK violation) just to get a working DB.

---

## 2. Keeping the tag counts correct

Which approach did you take, and why?

> Recompute the count live in `TagController` with
> `withCount(['bookmarks' => fn ($q) => $q->whereNull('archived_at')])`, bypassing the
> denormalised column. It's always correct the instant a bookmark is archived, with no
> counter to keep in sync, simplest and safest for the time budget (~12 tags, trivial cost).

Name at least one approach you considered and rejected, and what made you reject it.

> Keeping the denormalised counter and adjusting it on every archive/unarchive
> (increment/decrement per tag). Rejected: more moving parts, easy to drift, and every
> other write path to the pivot would also have to maintain it.

We have 25,000 bookmarks today. At 2.5 million, what breaks first?

> The live `COUNT` subquery per tag becomes expensive. it scans the pivot filtered by
> `archived_at` on every sidebar load. At that scale I'd go back to a denormalised
> counter kept in sync (events/observers) or a periodically refreshed cache.

---

## 3. Anything you interpreted, assumed or skipped

> Modelled archiving as a nullable `archived_at` timestamp (null = active) to satisfy
> "with timestamps" in one column. Backend is done (column, archive/unarchive endpoints,
> `?archived=1`, live counts). Known issue: exposing `archived_at` in `BookmarkResource`
> did not take effect (the file didn't shows as modified and the change never surfaces in the
> response, likely an environment/caching quirk ?). not solved in time. The archiving
> frontend (buttons + archived view) was not built, the hour was largely eaten by
> the seeder bug and the dev DB reseeding on restart. With another hour: fix the resource
> output and build the Vue UI.

---

## 4. Tools

Which AI tools did you use, and what for?

> Claude was used sparingly it never had access to my code, but I consulted it to identify
> the original issue with the seeder and to generate certain SQL queries.

Was there anywhere it steered you wrong?

> It pushed a composite index whose benefit I couldn't verify (the dev DB was empty
> during `EXPLAIN`, so the optimiser reported a full scan), kept it as reasonable but
> unproven. It also kept assuming the `archived_at` resource line was saved when it wasn't.