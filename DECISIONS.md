# Decisions

Keep this short — bullet points are fine. We care about the reasoning, not the
prose.

---

## 1. The bookmark list

What was actually wrong with it, and what did you change?

The old implementation did Bookmark::query()->with('tags')->get(), then:

filtered search/tag in PHP collections
paginated with forPage()
sorted only by created_at, ignoring is_pinned
That broke pinned-first ordering, produced wrong pagination slices, and triggered a full-table read with no SQL LIMIT.

>

Was there anything you noticed but deliberately did not fix? Why?
I didn’t notice any specific problem.
>

---

## 2. Keeping the tag counts correct

`tags.bookmarks_count` is a denormalised counter: the real answer lives in the
`bookmark_tag` pivot table, but I store a copy on `tags` so the sidebar does not
have to aggregate on every page load. Once bookmarks can be archived, that copy
can drift from the truth.

**Which approach did you take, and why?**

I kept `tags.bookmarks_count` as a stored counter, but I update it immediately when a bookmark is archived or unarchived.

That choice keeps the common read path fast: the sidebar can keep using the stored count instead of recalculating from the pivot table every time the page loads.
It also keeps the UI correct straight away, because the archive toggle changes the bookmark state and the tag counts in the same request.

The write path is a little more work, but archive/unarchive is rare compared with list rendering, so that tradeoff fits this app better.
Archiving sets `archived_at` and decrements the related tag counters; unarchiving clears `archived_at` and increments them back.
>

**Name at least one approach you considered and rejected, and what made you
reject it.**

I considered recomputing the sidebar counts from `bookmark_tag` every time `/tags` is requested.
I rejected it because it makes the common sidebar render do extra aggregation work on every page load, and it would still need special handling to exclude archived bookmarks.

>

**We have 25,000 bookmarks today. At 2.5 million, what breaks first in the
approach you picked?**

The first thing that starts to hurt is write amplification on archive/unarchive: every toggle touches the bookmark row and all of its related tags.
That is still bounded work, but at much larger scale it means more lock contention and more round trips per change, even though reads stay cheap.

>

---

## 3. Anything you interpreted, assumed or skipped

Ambiguities you resolved yourself, corners you cut, things you would do first if
you had another hour.
I had some problems initialiting the api container, the seeder inserted bookmark-tag links before inserting the bookmarks they pointed to, so the tag-links batch filled up first and referenced bookmark IDs that didn't exist yet, triggering a foreign key error and crashing the container.

I made the pivot-row flush always insert any pending bookmarks first, so every bookmark_id referenced by the tag links is guaranteed to already exist in the database before that batch runs.
>

---

## 4. Tools

Which AI tools did you use, and what for? There is no wrong answer here — we ask
because it helps us have a better conversation about the code, not because we
are scoring it.
I used GitHub Copilot that is integrated in Visual Studio Code, it helped me to understand quicker the code. Also when finding the errors to be fixed, I used it to verify my solution is in the correct approach.
>

Was there anywhere it steered you wrong, or suggested something you rejected?
I rejected some of the changes because I thought they could be implemented with far fewer modifications, and in some cases they felt over-engineered.
>
