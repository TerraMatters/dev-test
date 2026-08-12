<?php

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
        'archived_at',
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

    public function unarchiving(): void
    {
        $this->update(['archived_at' => date('Y-m-d H:i:s')]);
    }

    public function archiving(): void
    {
        $this->update(['archived_at' => null]);
    }
}
