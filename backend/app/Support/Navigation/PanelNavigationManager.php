<?php

namespace App\Support\Navigation;

use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;

/**
 * Filament's navigation manager, with the staff panel's groups remapped through
 * AdminNavigation (other panels are left as they are).
 */
class PanelNavigationManager extends NavigationManager
{
    public function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        if ($this->panel->getId() !== 'admin') {
            return $items;
        }

        return array_map(function (NavigationItem $item): NavigationItem {
            $group = $item->getGroup();
            if (is_string($group)) {
                $new = AdminNavigation::groupFor($group, $item->getLabel());
                $sort = AdminNavigation::sortFor($new, $item->getLabel());
                if ($new !== $group || $sort !== null) {
                    $item = clone $item;
                    $item->group($new);
                    if ($sort !== null) {
                        $item->sort($sort);
                    }
                }
            }

            return $item;
        }, $items);
    }
}
