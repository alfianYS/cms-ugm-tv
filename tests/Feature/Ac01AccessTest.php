<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Ac01AccessTest extends TestCase
{
    public function test_active_users_with_each_role_can_access_the_panel(): void
    {
        foreach (['pengaju', 'approver', 'operator', 'admin'] as $roleName) {
            $role = new Role(['name' => $roleName, 'guard_name' => 'web']);
            $user = new User(['is_active' => true]);
            $user->setRelation('roles', collect([$role]));

            $this->assertInstanceOf(FilamentUser::class, $user);
            $this->assertTrue($user->canAccessPanel(Panel::make()));
            $this->assertTrue($user->hasRole($roleName));
        }
    }

    public function test_inactive_user_cannot_access_the_panel(): void
    {
        $user = new User(['is_active' => false]);

        $this->assertFalse($user->canAccessPanel(Panel::make()));
    }

    public function test_password_reset_actions_are_disabled_in_panel_configuration(): void
    {
        $source = file_get_contents(base_path('app/Providers/Filament/AdminPanelProvider.php'));

        $this->assertStringContainsString('->passwordReset(requestAction: null, resetAction: null)', $source);
    }
}
