<?php
/*
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Bookmark extends Model
{
    protected $fillable = [
        'title',
        'url',
        'domain',
        'description',
        'is_pinned',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
        ];
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }
}
*/ // old code, replaced with new code below


// New code with archiving functionality added
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Bookmark extends Model
{
    protected $fillable = [
        'title',
        'url',
        'domain',
        'description',
        'is_pinned',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Archive this bookmark and keep every attached tag's denormalised
     * count in sync, atomically, in the same transaction.
     */
    public function archive(): void
    {
        if ($this->isArchived()) {
            return;
        }

        DB::transaction(function () {
            $this->forceFill(['archived_at' => now()])->save();

            Tag::whereIn('id', $this->tags()->pluck('tags.id'))
                ->decrement('bookmarks_count');
        });
    }

    public function unarchive(): void
    {
        if (! $this->isArchived()) {
            return;
        }

        DB::transaction(function () {
            $this->forceFill(['archived_at' => null])->save();

            Tag::whereIn('id', $this->tags()->pluck('tags.id'))
                ->increment('bookmarks_count');
        });
    }
}