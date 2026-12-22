<?php

namespace App\Enums;

enum MembershipRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Cashier = 'cashier';
    case Warehouse = 'warehouse';

    public const PERMISSIONS = [
        'workspace.view',
        'settings.manage',
        'team.manage',
        'locations.manage',
        'catalog.view',
        'catalog.manage',
        'inventory.view',
        'inventory.manage',
        'purchasing.view',
        'purchasing.manage',
        'sales.view',
        'sales.review',
        'returns.view',
        'returns.manage',
        'returns.refund_override',
        'discounts.apply',
        'discounts.unlimited',
        'cash-sessions.view',
        'pos-devices.manage',
        'reports.view',
        'support.view',
    ];

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Dueño',
            self::Admin => 'Administrador',
            self::Cashier => 'Cajero',
            self::Warehouse => 'Almacén',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Control total de la tienda, equipo, configuración y operación.',
            self::Admin => 'Operación, equipo y configuración, sin poder modificar a los dueños.',
            self::Cashier => 'Consulta de catálogo, ventas y cajas de la tienda.',
            self::Warehouse => 'Catálogo, inventario, proveedores, compras y facturas.',
        };
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner, self::Admin => self::PERMISSIONS,
            self::Cashier => [
                'workspace.view',
                'catalog.view',
                'sales.view',
                'returns.view',
                'returns.manage',
                'discounts.apply',
                'cash-sessions.view',
                'support.view',
            ],
            self::Warehouse => [
                'workspace.view',
                'catalog.view',
                'catalog.manage',
                'inventory.view',
                'inventory.manage',
                'purchasing.view',
                'purchasing.manage',
                'support.view',
            ],
        };
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public function canOperatePos(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Cashier], true);
    }

    /**
     * @return list<string>
     */
    public static function permissionList(): array
    {
        return self::PERMISSIONS;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string, description: string, can_operate_pos: bool}>
     */
    public static function definitions(): array
    {
        return array_map(
            fn (self $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
                'description' => $role->description(),
                'can_operate_pos' => $role->canOperatePos(),
            ],
            self::cases(),
        );
    }
}
