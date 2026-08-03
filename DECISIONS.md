# Decisions

Keep this short — bullet points are fine. We care about the reasoning, not the
prose.

---

## 1. The bookmark list

What was actually wrong with it, and what did you change?

>The ordering was done after loading all the bookmarks, in memory.
I changed the ordering to the SQL request by adding orderByDesc('is_pinned') and latest('created_at'). 

Was there anything you noticed but deliberately did not fix? Why?

>It may be possible to filter when searching directly in the SQL request, but I would have to experiment for a bit longer.

---

## 2. Keeping the tag counts correct

`tags.bookmarks_count` is a denormalised counter: the real answer lives in the
`bookmark_tag` pivot table, but we store a copy on `tags` so the sidebar does not
have to aggregate on every page load. Once bookmarks can be archived, that copy
can drift from the truth.

**Which approach did you take, and why?**

>Added a 'archived_at' datetime variable to Bookmarks.php and two functions to archive and unarchive. Then changed the SQL filter request in BookmarkController.php to include this change.
I also modified the bookmarks function on Tags.php to count only active bookmarks. This has the unfortunate effect of not being able to count archived bookmarks.

**Name at least one approach you considered and rejected, and what made you
reject it.**

>Making a second table for archived bookmarks. For huge amount of bookmarks, it would be faster for the SQL query, but it is longer to program.
This would also solve the bookmarks_count issue. 

**We have 25,000 bookmarks today. At 2.5 million, what breaks first in the
approach you picked?**

>The SQL query maybe? The table could be divided in archived and active which would speed up the query. 

---

## 3. Anything you interpreted, assumed or skipped

Ambiguities you resolved yourself, corners you cut, things you would do first if
you had another hour.

>First of all, this is my first time with php and Laravel. So I took 1h30 instead of 1h because I had to grossly learn the language. 
Then I have issues with running the api. Localhost:3000 works, but I get [GET] "http://localhost:8000/api/bookmarks?page=1": <no response> NetworkError when attempting to fetch resource. so I had to improvise and base my answer on what was written before, going from the principle that everything worked.
For those two reasons, I had to use AI more than I usually do, mostly to check if what I wrote could work, since I couldn't verify that.

---

## 4. Tools

Which AI tools did you use, and what for? There is no wrong answer here — we ask
because it helps us have a better conversation about the code, not because we
are scoring it.

>I used Clause, because that was the first AI I thought of. I have no problem using any. I generally don't trust whatever answer they give so I fact them regurlarly.

Was there anywhere it steered you wrong, or suggested something you rejected?

>Used now() instead of date('Y-m-d H:i:s'). Which seems like it wouldn't work upon very fast search on internet?
It also proposed to write an activeBookmarks function in Tags.php but forgot to return a belongsToMany when the function asked for one.
