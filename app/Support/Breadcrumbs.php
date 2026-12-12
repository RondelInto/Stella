<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Breadcrumb trail for the header: Stella's Cuisine > Section > List page > (current page title).
 * The current page title is the page's own $header, added by the header component.
 *
 * Sections follow the sidebar headings. To add a module, add its route-name prefix below.
 */
class Breadcrumbs
{
    /** Route-name prefix => [sidebar section, list page label, list route]. */
    private const MAP = [
        'stock-levels' => ['Inventory', 'Stock Levels', 'stock-levels.index'],
        'inventory-transactions' => ['Inventory', 'Transaction History', 'inventory-transactions.index'],
        'stock-counts' => ['Inventory', 'Stock Counts', 'stock-counts.index'],
        'inventory-items' => ['Inventory', 'Items', 'inventory-items.index'],
        'stock-transfers' => ['Inventory', 'Stock Transfers', 'stock-transfers.index'],
        'production' => ['Production', 'Production History', 'production.index'],
        'sales-imports' => ['Sales', 'POS Sales Imports', 'sales-imports.index'],
        'analysis' => ['Sales', 'Sales Analysis', 'analysis.index'],
        'reports' => ['Reports', 'Reports', 'reports.index'],
        'system-overview' => ['Reports', null, null],
        'sops' => ['Procedures', 'SOP Library', 'sops.index'],
        'products' => ['Catalog', 'Products', 'products.index'],
        'inventory-categories' => ['Catalog', 'Categories', 'inventory-categories.index'],
        'users' => ['Administration', 'Employees', 'users.index'],
        'roles' => ['Administration', 'Roles', 'roles.index'],
        'locations' => ['Administration', 'Locations', 'locations.index'],
        'profile' => ['Account', null, null],
    ];

    /** Pages that have their own sidebar link, so the list page is not shown in front of them. */
    private const OWN_SIDEBAR_LINK = [
        'inventory-transactions.create',
        'production.planning',
        'production.create',
    ];

    /**
     * Crumbs between the system name and the current page title.
     *
     * @return array<int, array{label: string, url: string|null}>
     */
    public static function forCurrentRoute(): array
    {
        $name = Route::currentRouteName();
        if (! $name) {
            return [];
        }

        $prefix = str_contains($name, '.') ? substr($name, 0, strrpos($name, '.')) : $name;
        // sops.versions.show -> sops
        $prefix = array_key_exists($prefix, self::MAP) ? $prefix : explode('.', $name)[0];
        if (! array_key_exists($prefix, self::MAP)) {
            return [];
        }

        [$section, $listLabel, $listRoute] = self::MAP[$prefix];
        $crumbs = [['label' => __($section), 'url' => null]];

        if ($listRoute && $name !== $listRoute && ! in_array($name, self::OWN_SIDEBAR_LINK, true)) {
            $list = ['label' => __($listLabel), 'url' => route($listRoute)];
            // "Reports > Reports" reads oddly: the linked list page replaces a section of the same name.
            if ($listLabel === $section) {
                $crumbs[0] = $list;
            } else {
                $crumbs[] = $list;
            }
        }

        return $crumbs;
    }
}
