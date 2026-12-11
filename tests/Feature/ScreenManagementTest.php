<?php

use App\Filament\Resources\Screens\ScreenResource;
use App\Models\Screen;
use App\Models\User;
use App\Services\ScreenManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
        Role::create(['name' => $role, 'guard_name' => 'web']);
    }
});

function screenActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('admin can register and maintain screens with audit history', function () {
    $admin = screenActor('admin');
    $service = app(ScreenManagementService::class);
    $screen = $service->create(['name' => 'Main', 'orientation' => 'landscape', 'is_active' => true], $admin);
    $screen = $service->update($screen, ['location' => 'Gedung A', 'resolution_width' => 1920, 'resolution_height' => 1080], $admin);

    expect($screen->location)->toBe('Gedung A')
        ->and($screen->resolution_width)->toBe(1920)
        ->and(Activity::query()->where('subject_type', Screen::class)->where('subject_id', $screen->id)->count())->toBe(2);
});

test('non-admin cannot modify screen inventory', function () {
    expect(fn () => app(ScreenManagementService::class)->create(['name' => 'Nope'], screenActor('operator')))
        ->toThrow(ValidationException::class);
});

test('screen resource denies operator inventory write actions', function () {
    $operator = screenActor('operator');
    $this->actingAs($operator);
    expect(ScreenResource::canViewAny())->toBeTrue();
    expect($operator->can('create', Screen::class))->toBeFalse();
});
