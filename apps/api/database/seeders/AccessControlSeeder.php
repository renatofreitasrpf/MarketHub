<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [];

        foreach ([
            ['name' => 'catalog.manage', 'description' => 'Manage product and category catalog'],
            ['name' => 'inventory.view', 'description' => 'View inventory balances and movements'],
            ['name' => 'inventory.manage', 'description' => 'Record inventory movements and thresholds'],
            ['name' => 'orders.view', 'description' => 'View customer orders'],
            ['name' => 'orders.manage', 'description' => 'Process and update customer orders'],
            ['name' => 'pos.operate', 'description' => 'Open cashier shifts and record point-of-sale transactions'],
            ['name' => 'customers.view', 'description' => 'View customer information'],
            ['name' => 'reports.view', 'description' => 'View operational and sales reports'],
            ['name' => 'staff.manage', 'description' => 'Create employees and assign non-administrator roles'],
            ['name' => 'staff.administer', 'description' => 'Assign administrator role'],
        ] as $attributes) {
            $permission = Permission::updateOrCreate(
                ['name' => $attributes['name']],
                ['description' => $attributes['description']],
            );

            $permissions[$permission->name] = $permission->id;
        }

        $roles = [
            'administrator' => [
                'name' => 'Administrador',
                'description' => 'Acesso completo ao sistema.',
                'permissions' => array_keys($permissions),
            ],
            'manager' => [
                'name' => 'Gerente',
                'description' => 'Gerencia a operação da loja e acompanha relatórios.',
                'permissions' => [
                    'catalog.manage',
                    'inventory.view',
                    'inventory.manage',
                    'orders.view',
                    'orders.manage',
                    'pos.operate',
                    'customers.view',
                    'reports.view',
                    'staff.manage',
                ],
            ],
            'stockkeeper' => [
                'name' => 'Estoquista',
                'description' => 'Gerencia catálogo e estoque.',
                'permissions' => [
                    'catalog.manage',
                    'inventory.view',
                    'inventory.manage',
                ],
            ],
            'attendant' => [
                'name' => 'Atendente',
                'description' => 'Atende clientes e processa pedidos.',
                'permissions' => [
                    'orders.view',
                    'orders.manage',
                    'pos.operate',
                    'customers.view',
                ],
            ],
        ];

        foreach ($roles as $slug => $attributes) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $attributes['name'],
                    'description' => $attributes['description'],
                ],
            );
            $role->permissions()->sync(array_map(
                fn (string $permission) => $permissions[$permission],
                $attributes['permissions'],
            ));
        }
    }
}
