# Decisions

Keep this short — bullet points are fine. We care about the reasoning, not the
prose.

---

## 1. The bookmark list

What was actually wrong with it, and what did you change?

The endpoint was loading every bookmark in the table (Bookmark::query()->with('tags')->get()) and then doing all the filtering, sorting and pagination in PHP on top of an Eloquent Collection. With ~25k rows that's a full table scan plus a full set of tag joins on every single request, page or no page — that's the "slower than it has any right to be" part. It was also wrong on top of being slow: it only ever sorted by created_at, so is_pinned was never taken into account and pinned bookmarks didn't float to the top like they're supposed to.

I rewrote index() to build the search, tag filter, ordering and pagination as query constraints instead of Collection operations, so MySQL does the filtering and only the current page's 20 rows ever get hydrated into PHP. Search now uses LOWER(...) LIKE on both title and url so it stays case-insensitive on both SQLite (tests) and MySQL (real DB) regardless of collation. The tag filter uses whereHas('tags', ...) instead of loading and checking every bookmark's tags in memory. Sorting is ORDER BY is_pinned DESC, created_at DESC. The total count for meta.total is taken before pagination is applied, on the filtered-but-unpaginated query, so it reflects the real filtered count rather than the page size.

Was there anything you noticed but deliberately did not fix? Why?

is_pinned has no index, so the ORDER BY is_pinned DESC, created_at DESC is a full sort rather than an index-assisted one. It's fine at 25k rows and the tests don't require it, so I left it alone rather than adding a migration for something not in scope — but at real production volume I'd add a composite index on (is_pinned, created_at).

Also, unrelated to the actual task: phpunit.xml declares a Unit test suite pointing at tests/Unit, but that directory doesn't exist in the repo, so php artisan test refused to run at all until I created an empty tests/Unit/ folder. Didn't touch phpunit.xml or add any test files just made the directory PHPUnit expects exist.

---

## 2. Keeping the tag counts correct

`tags.bookmarks_count` is a denormalised counter: the real answer lives in the
`bookmark_tag` pivot table, but we store a copy on `tags` so the sidebar does not
have to aggregate on every page load. Once bookmarks can be archived, that copy
can drift from the truth.

**Which approach did you take, and why?**

I kept the archive logic out of the controller and put archive()/unarchive() methods directly on the Bookmark model, wrapped in a DB::transaction. Each one flips archived_at and, in the same transaction, adjusts every attached tag's bookmarks_count with a bulk increment()/decrement() — so it compiles to something like UPDATE tags SET bookmarks_count = bookmarks_count - 1 WHERE id IN (...). That's atomic at the database level; there's no read-the-count-then-write-it-back race in PHP, and the counter is correct the instant the request finishes, not on some later job.

I put this on the model rather than in the controller because "archive a bookmark and keep counts consistent" is a business rule, not a request-handling concern. If archiving ever needs to happen from somewhere other than this one endpoint — a bulk action, a console command, a queue job — the logic is already in the right place and the controller stays a thin translation layer between HTTP and the model.

**Name at least one approach you considered and rejected, and what made you
reject it.**

I considered dropping the stored counter entirely and just having /api/tags compute counts live — COUNT(*) over the pivot table joined to bookmarks, filtered on archived_at IS NULL. I rejected it because the README already explains the counter exists specifically so the sidebar doesn't have to aggregate on every page load. Switching to a live count would remove that guarantee and make the sidebar's query cost scale with total bookmark volume on every single request — trading a rare write-time cost for a constant read-time cost on the page that loads most often.

**We have 25,000 bookmarks today. At 2.5 million, what breaks first in the
approach you picked?**

Not the archive operation's cost itself — updating counts for one bookmark's tags is a handful of row updates no matter how big the table gets, since it's scoped to that bookmark's own tags, not the whole table. What breaks first is row-lock contention on popular tags. If a tag like "javascript" is attached to hundreds of thousands of bookmarks, every archive/unarchive touching that tag takes a row lock on that one tags row. Under real concurrency — lots of users archiving bookmarks at once, many of which share a handful of popular tags — those transactions start serializing against each other, or in bad cases deadlocking against other writes hitting the same row. At 25k rows with light usage you'd never notice; at 2.5M rows with real traffic, that's the first thing to feel.

---

## 3. Anything you interpreted, assumed or skipped

Ambiguities you resolved yourself, corners you cut, things you would do first if
you had another hour.

I had to figure out a couple of things on my own for the archiving requirement. The point about recording when it happened made me think a single nullable timestamp column was enough on its own. That already tells you the current state so a separate boolean column would just risk getting out of sync later. A full history table would have been more work but nothing in the spec asked for that anyway.

For the archive controls in the interface I went with two explicit endpoints instead of one that toggles based on the request body. The separate routes felt simpler to call and reason about from the frontend side.

I skipped writing any automated tests for this task since the brief said there are none and the spec counts as done. I just checked the behavior manually in tinker and against the live api to make sure tag counts went down on archive and came back on unarchive plus the filter worked.

There was also a bug in the seeder that I fixed even though it was not part of the assigned tasks. The flush timing was off between bookmarks and the pivot rows so I reordered it so the main rows always commit first. I also had to create an empty tests unit folder because the config expected it.

With another hour I would probably build out the frontend button and archived view plus the live sidebar counts. Maybe add some feature tests too even if they were not required just to keep the count logic safe from future changes.
---

## 4. Tools

Which AI tools did you use, and what for? There is no wrong answer here — we ask
because it helps us have a better conversation about the code, not because we
are scoring it.

I used Claude for:

Diagnosing the Task 1 bug (the list loading the whole table into memory instead of querying, and missing the is_pinned sort).

Designing and writing the Task 2 archive/unarchive feature — the migration, the controller changes, and reasoning through where the tag-count logic should live and why.

Debugging two environment issues that weren't part of either task but blocked me from testing anything: a stale Docker volume that had migrations recorded but no actual data, and a real bug in the seeder itself (bookmark rows and pivot rows were flushed to the database on different chunk-size thresholds, so pivot inserts could occasionally reference bookmark IDs not committed yet, causing a foreign-key violation).

Was there anywhere it steered you wrong, or suggested something you rejected?

Nothing on the actual application logic — the query fix and the archive/tag-count approach both worked as designed on the first pass, verified against the test suite and manually via tinker and direct API calls. The one wrong turn was small and tooling-related: it initially suggested curl -X PATCH ... for testing the endpoints, which doesn't work in PowerShell because curl is aliased to Invoke-WebRequest there and doesn't support -X; had to switch to Invoke-RestMethod -Method Patch instead.
