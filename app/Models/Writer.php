<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Writer extends Model
{
    /** @use HasFactory<\Database\Factories\WriterFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'expertise', 'topics', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Two letters standing in for a face.
     *
     * mb_* throughout: bylines here are as often Armenian as Latin, and
     * substr() would slice a multi-byte character in half.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $letters = match (count($words)) {
            0 => '',
            1 => mb_substr($words[0], 0, 1),
            default => mb_substr($words[0], 0, 1).mb_substr(end($words), 0, 1),
        };

        return mb_strtoupper($letters) ?: '-';
    }
}
