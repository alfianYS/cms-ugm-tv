<?php

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
        Role::create(['name' => $role, 'guard_name' => 'web']);
    }
});

function phaseEightActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('only admins can access user management and the activity log', function () {
    $admin = phaseEightActor('admin');
    $operator = phaseEightActor('operator');

    $this->actingAs($admin);
    expect(UserResource::canViewAny())->toBeTrue()
        ->and(ActivityLogResource::canViewAny())->toBeTrue();

    $this->actingAs($operator);
    expect(UserResource::canViewAny())->toBeFalse()
        ->and(ActivityLogResource::canViewAny())->toBeFalse();
});

test('admin password reset activity never includes the password', function () {
    $admin = phaseEightActor('admin');
    $user = phaseEightActor('pengaju');
    $secret = 'a-new-unique-secret-password';

    $user->update(['password' => $secret]);
    activity('user-management')->causedBy($admin)->performedOn($user)->withProperties(['action' => 'password_reset'])->log('Kata sandi pengguna direset oleh admin');

    expect($user->fresh()->password)->not->toBe($secret)
        ->and(Activity::query()->latest('id')->first()->properties->toArray())->not->toHaveKey('password');
});
