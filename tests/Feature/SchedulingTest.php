<?php

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Services\ScheduleService;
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

function schedulingUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function scheduleCandidate(User $owner, ContentStatus $status = ContentStatus::Approved): ContentRequest
{
    return ContentRequest::create([
        'user_id' => $owner->id,
        'title' => 'Approved content',
        'status' => $status,
        'requested_start_at' => now()->addDay(),
        'requested_end_at' => now()->addDays(2),
    ]);
}

function activeScreen(): Screen
{
    return Screen::create(['name' => 'Layar Utama', 'orientation' => 'landscape', 'is_active' => true]);
}

test('operator schedules approved content to an active registered screen', function () {
    $operator = schedulingUser('operator');
    $request = scheduleCandidate(schedulingUser('pengaju'));
    $screen = activeScreen();
    $start = now()->addHours(2)->startOfMinute();
    $end = $start->copy()->addHours(2);

    $schedule = app(ScheduleService::class)->create($request, $screen, $start, $end, $operator);

    expect($schedule)->toBeInstanceOf(Schedule::class)
        ->and($schedule->screen->is($screen))->toBeTrue()
        ->and($schedule->contentRequest->fresh()->status)->toBe(ContentStatus::Scheduled)
        ->and($schedule->sync_status)->toBe(SyncStatus::Pending)
        ->and($schedule->creator->is($operator))->toBeTrue();
    expect(Activity::query()->where('subject_type', Schedule::class)->where('subject_id', $schedule->id)->exists())->toBeTrue();
});

test('operator may schedule expired content with a new schedule', function () {
    $operator = schedulingUser('operator');
    $request = scheduleCandidate(schedulingUser('pengaju'), ContentStatus::Expired);
    $start = now()->addDay();

    $schedule = app(ScheduleService::class)->create($request, activeScreen(), $start, $start->copy()->addHour(), $operator);

    expect($schedule->contentRequest->fresh()->status)->toBe(ContentStatus::Scheduled);
});

test('schedule rejects content that is not approved or expired', function () {
    $operator = schedulingUser('operator');
    $request = scheduleCandidate(schedulingUser('pengaju'), ContentStatus::Submitted);
    $start = now()->addDay();

    expect(fn () => app(ScheduleService::class)->create($request, activeScreen(), $start, $start->copy()->addHour(), $operator))
        ->toThrow(ValidationException::class);
    expect(Schedule::count())->toBe(0);
});

test('schedule rejects an inactive screen', function () {
    $operator = schedulingUser('operator');
    $request = scheduleCandidate(schedulingUser('pengaju'));
    $screen = Screen::create(['name' => 'Nonaktif', 'is_active' => false]);
    $start = now()->addDay();

    expect(fn () => app(ScheduleService::class)->create($request, $screen, $start, $start->copy()->addHour(), $operator))
        ->toThrow(ValidationException::class);
});

test('schedule obeys BR-016 time boundaries', function () {
    $operator = schedulingUser('operator');
    $request = scheduleCandidate(schedulingUser('pengaju'));
    $screen = activeScreen();
    $service = app(ScheduleService::class);

    expect(fn () => $service->create($request, $screen, now()->subMinute(), now()->addHour(), $operator))
        ->toThrow(ValidationException::class);

    $sameTime = now()->addHour();
    expect(fn () => $service->create($request, $screen, $sameTime, $sameTime, $operator))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->create($request, $screen, now()->addHours(2), now()->addHour(), $operator))
        ->toThrow(ValidationException::class);
});

test('only operators may schedule content', function () {
    $request = scheduleCandidate(schedulingUser('pengaju'));
    $start = now()->addDay();

    expect(fn () => app(ScheduleService::class)->create($request, activeScreen(), $start, $start->copy()->addHour(), schedulingUser('approver')))
        ->toThrow(ValidationException::class);
});

test('one active schedule per content request is enforced by service and database', function () {
    $operator = schedulingUser('operator');
    $request = scheduleCandidate(schedulingUser('pengaju'));
    $screen = activeScreen();
    $start = now()->addDay();
    $service = app(ScheduleService::class);
    $service->create($request, $screen, $start, $start->copy()->addHour(), $operator);

    expect(fn () => $service->create($request->fresh(), $screen, $start->copy()->addHours(2), $start->copy()->addHours(3), $operator))
        ->toThrow(ValidationException::class);
    expect(Schedule::where('content_request_id', $request->id)->count())->toBe(1);
});

test('operator resource is unavailable to non-operators', function () {
    $this->actingAs(schedulingUser('approver'));
    $this->get('/admin/schedules')->assertForbidden();
});
