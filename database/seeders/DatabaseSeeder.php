<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        foreach (['pengaju', 'approver', 'operator', 'admin'] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        foreach ([
            'pengaju' => 'Pengaju Demo',
            'approver' => 'Approver Demo',
            'operator' => 'Operator Demo',
            'admin' => 'Admin Demo',
        ] as $roleName => $name) {
            $user = User::updateOrCreate(
                ['email' => $roleName.'@example.com'],
                ['name' => $name, 'password' => 'password', 'is_active' => true],
            );

            $user->syncRoles([$roleName]);
        }
    }
}
