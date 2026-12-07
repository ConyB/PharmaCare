<?php

namespace App\Support;

use App\Enums\RoleCode;
use Illuminate\Support\Str;

/**
 * The sidebar, defined once (ROLE_PERMISSION_MATRIX.md section 29). Each item
 * lists the roles that see it. `route` is null until the page exists; such items
 * are shown but do not navigate. Hiding an item is not security: pages are
 * protected by middleware when they are built.
 */
class Navigation
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definition(): array
    {
        $all = [RoleCode::Admin, RoleCode::Pharmacist, RoleCode::Cashier];
        $staff = [RoleCode::Admin, RoleCode::Pharmacist];
        $admin = [RoleCode::Admin];

        return [
            ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'roles' => $all],
            ['id' => 'inventory', 'label' => 'Inventory', 'icon' => 'package', 'section' => 'Operations', 'roles' => $all, 'children' => [
                ['id' => 'medicines', 'label' => 'Medicines', 'icon' => 'pill', 'route' => 'medicines.index', 'roles' => $all],
                ['id' => 'categories', 'label' => 'Categories', 'icon' => 'tags', 'route' => 'categories.index', 'roles' => $staff],
                ['id' => 'stock', 'label' => 'Current Stock', 'icon' => 'boxes', 'route' => 'stock.index', 'roles' => $all],
                ['id' => 'movements', 'label' => 'Stock Movements', 'icon' => 'arrow-left-right', 'route' => 'stock-movements.index', 'roles' => $staff],
            ]],
            ['id' => 'procurement', 'label' => 'Procurement', 'icon' => 'shopping-cart', 'roles' => $staff, 'children' => [
                ['id' => 'suppliers', 'label' => 'Suppliers', 'icon' => 'truck', 'route' => 'suppliers.index', 'roles' => $staff],
                ['id' => 'purchases', 'label' => 'Purchases', 'icon' => 'clipboard-list', 'route' => 'purchases.index', 'roles' => $staff],
            ]],
            ['id' => 'sales', 'label' => 'Sales', 'icon' => 'receipt-text', 'roles' => $all, 'children' => [
                ['id' => 'pos', 'label' => 'Point of Sale', 'icon' => 'monitor-smartphone', 'route' => 'pos.index', 'roles' => $all],
                ['id' => 'sales-history', 'label' => 'Sales History', 'icon' => 'history', 'route' => 'sales.index', 'roles' => $all],
                ['id' => 'receipts', 'label' => 'Receipts', 'icon' => 'receipt', 'route' => 'receipts.index', 'roles' => $all],
            ]],
            ['id' => 'pharmacy', 'label' => 'Pharmacy', 'icon' => 'cross', 'roles' => $staff, 'children' => [
                ['id' => 'prescriptions', 'label' => 'Prescriptions', 'icon' => 'file-text', 'route' => 'prescriptions.index', 'roles' => $staff],
            ]],
            ['id' => 'customers', 'label' => 'Customers', 'icon' => 'users-round', 'route' => 'customers.index', 'roles' => $all],
            ['id' => 'alerts', 'label' => 'Alerts', 'icon' => 'bell-ring', 'roles' => $all, 'children' => [
                ['id' => 'low-stock', 'label' => 'Low Stock', 'icon' => 'package-minus', 'route' => 'alerts.low-stock', 'roles' => $all],
                ['id' => 'expiry-alerts', 'label' => 'Expiry Alerts', 'icon' => 'calendar-clock', 'route' => 'alerts.expiry', 'roles' => $all],
            ]],
            ['id' => 'reports', 'label' => 'Reports', 'icon' => 'chart-no-axes-combined', 'section' => 'Management', 'route' => 'reports.index', 'roles' => $staff],
            ['id' => 'administration', 'label' => 'Administration', 'icon' => 'shield-check', 'roles' => $admin, 'children' => [
                ['id' => 'branches', 'label' => 'Branches', 'icon' => 'building-2', 'route' => 'branches.index', 'roles' => $admin],
                ['id' => 'users', 'label' => 'Users', 'icon' => 'user-cog', 'route' => 'users.index', 'roles' => $admin],
            ]],
            ['id' => 'profile', 'label' => 'Profile', 'icon' => 'circle-user-round', 'section' => 'Account', 'route' => 'profile.edit', 'roles' => $all],
            ['id' => 'settings', 'label' => 'System Settings', 'icon' => 'settings', 'route' => 'settings.edit', 'roles' => $admin],
        ];
    }

    /**
     * Whether a sidebar item's route is the current page or a nested page of the same module.
     * Only an `.index` route widens, and only to everything before `.index`: `categories.index`
     * is also active on `categories.show`, but `reports.sales` is not active on `reports.stock`.
     * A route without a dot, such as `dashboard`, widens to `dashboard.*`.
     */
    public static function isActive(string $route): bool
    {
        $module = str_ends_with($route, '.index') ? Str::beforeLast($route, '.index') : $route;

        return request()->routeIs($route, $module.'.*');
    }

    /**
     * The sidebar a role may see, split into labelled groups like the prototype.
     *
     * @return list<list<array<string, mixed>>>
     */
    public static function forRole(RoleCode $role): array
    {
        $items = [];

        foreach (self::definition() as $item) {
            if (! in_array($role, $item['roles'], true)) {
                continue;
            }

            if (isset($item['children'])) {
                $item['children'] = array_values(array_filter(
                    $item['children'],
                    fn (array $child): bool => in_array($role, $child['roles'], true),
                ));

                if ($item['children'] === []) {
                    continue;
                }
            }

            $items[] = $item;
        }

        $groups = [];

        foreach ($items as $item) {
            if (isset($item['section']) || $groups === []) {
                $groups[] = [];
            }

            $groups[array_key_last($groups)][] = $item;
        }

        return $groups;
    }

    /**
     * The labels a role sees, flattened.
     *
     * @return list<string>
     */
    public static function labelsFor(RoleCode $role): array
    {
        $labels = [];

        foreach (self::forRole($role) as $group) {
            foreach ($group as $item) {
                $labels[] = $item['label'];

                foreach ($item['children'] ?? [] as $child) {
                    $labels[] = $child['label'];
                }
            }
        }

        return $labels;
    }
}
