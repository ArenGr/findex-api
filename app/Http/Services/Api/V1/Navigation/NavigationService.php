<?php

namespace App\Http\Services\Api\V1\Navigation;

use App\Models\NavigationItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class NavigationService
{
    /**
     * @return Collection<int,Model>
     */
    public function getNavigation(): Collection
    {
        return NavigationItem::query()
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->get();
    }
}
