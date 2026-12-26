<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NavigationItem extends Model
{
    protected $fillable = [
        'slug',
        'type',
        'label',
        'icon',
        'url',
        'sort_order',
        'is_enabled',
        'groups',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'groups' => 'array',
        ];
    }
}
