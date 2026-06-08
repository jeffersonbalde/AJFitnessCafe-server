<?php

namespace App\Services;

class AdminPermissions
{
    /**
     * @return array<string, list<string>>
     */
    private static function matrix(): array
    {
        return [
            'owner' => [
                'dashboard.view',
                'analytics.view',
                'customers.view',
                'customers.update',
                'pos.use',
                'pos.receipt.view',
                'orders.view',
                'orders.update',
                'orders.reconcile',
                'orders.export',
                'catalog.view',
                'catalog.manage',
                'inventory.view',
                'inventory.adjust',
                'audit.view',
                'settings.view',
                'settings.update',
                'security.sessions.view',
                'security.sessions.revoke',
                'ops.board.view',
            ],
            'manager' => [
                'dashboard.view',
                'analytics.view',
                'customers.view',
                'customers.update',
                'pos.use',
                'pos.receipt.view',
                'orders.view',
                'orders.update',
                'orders.reconcile',
                'orders.export',
                'catalog.view',
                'catalog.manage',
                'inventory.view',
                'inventory.adjust',
                'audit.view',
                'settings.view',
                'ops.board.view',
            ],
            'staff' => [
                'dashboard.view',
                'customers.view',
                'pos.use',
                'pos.receipt.view',
                'orders.view',
                'orders.update',
                'orders.reconcile',
                'inventory.view',
                'ops.board.view',
            ],
            'viewer' => [
                'dashboard.view',
                'analytics.view',
                'customers.view',
                'orders.view',
                'ops.board.view',
                'catalog.view',
                'inventory.view',
                'audit.view',
                'settings.view',
            ],
            'customer' => [],
        ];
    }

    /**
     * @return list<string>
     */
    public static function forRole(?string $role): array
    {
        $r = strtolower(trim((string) $role));
        return self::matrix()[$r] ?? [];
    }

    public static function has(?string $role, string $permission): bool
    {
        return in_array($permission, self::forRole($role), true);
    }

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        $all = [];
        foreach (self::matrix() as $perms) {
            $all = array_merge($all, $perms);
        }
        return array_values(array_unique($all));
    }
}

