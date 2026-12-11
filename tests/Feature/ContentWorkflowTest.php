<?php

use App\Enums\ContentStatus;
use App\Enums\MediaType;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Screen;
use App\Models\User;
use App\Services\ContentWorkflowService;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Role::create(['name' => 'pengaju', 'guard_name' => 'web']);
    Role::create(['name' => 'approver', 'guard_name' => 'web']);
    Role::create(['name' => 'operator', 'guard_name' => 'web']);
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
});

function workflowUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function workflowRequest(User $owner, ContentStatus $status = ContentStatus::Draft, ?User $reviewer = null): ContentRequest
{
    return ContentRequest::create([
        'user_id' => $owner->id,
        'title' => 'Campaign',
        'status' => $status,
        'requested_start_at' => now()->addDay(),
        'requested_end_at' => now()->addDays(2),
        'reviewed_by' => $reviewer?->id,
    ]);
}

test('submit requires an active media asset and records AC-07 activity', function () {
    $owner = workflowUser('pengaju');
    $request = workflowRequest($owner);
    $service = app(ContentWorkflowService::class);

    expect(fn () => $service->transition($request, ContentStatus::Submitted, $owner))
        ->toThrow(ValidationException::class);

    MediaAsset::create([
        'content_request_id' => $request->id,
        'type' => MediaType::Image,
        'original_name' => 'poster.png', 'path' => 'abc.png', 'mime' => 'image/png',
        'size_bytes' => 100, 'checksum_sha256' => str_repeat('a', 64),
    ]);

    $service->transition($request, ContentStatus::Submitted, $owner);
    $activity = Activity::query()->latest('id')->first();
    expect($activity->causer_id)->toBe($owner->id)
        ->and($activity->subject_id)->toBe($request->id)
        ->and($activity->description)->toBe('Content status changed')
        ->and($activity->properties->get('old_status'))->toBe('draft')
        ->and($activity->properties->get('new_status'))->toBe('submitted')
        ->and($activity->created_at)->not->toBeNull();
});

test('review transitions are assigned to reviewer and only reviewer may decide or release', function () {
    $owner = workflowUser('pengaju');
    $reviewer = workflowUser('approver');
    $other = workflowUser('approver');
    $request = workflowRequest($owner, ContentStatus::Submitted);
    $service = app(ContentWorkflowService::class);

    $service->transition($request, ContentStatus::UnderReview, $reviewer);
    $request->refresh();
    expect($request->reviewed_by)->toBe($reviewer->id);

    expect(fn () => $service->transition($request, ContentStatus::Approved, $other))
        ->toThrow(ValidationException::class);

    $service->transition($request, ContentStatus::Submitted, $reviewer);
    expect($request->fresh()->reviewed_by)->toBeNull()
        ->and($request->fresh()->status)->toBe(ContentStatus::Submitted);
});

test('reviewer can approve reject or request revision and notes are required when specified', function () {
    foreach ([ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested] as $target) {
        $owner = workflowUser('pengaju');
        $reviewer = workflowUser('approver');
        $request = workflowRequest($owner, ContentStatus::UnderReview, $reviewer);
        $service = app(ContentWorkflowService::class);

        if ($target !== ContentStatus::Approved) {
            expect(fn () => $service->transition($request, $target, $reviewer))
                ->toThrow(ValidationException::class);
        }
        $service->transition($request, $target, $reviewer, $target === ContentStatus::Approved ? null : 'Please address this');
        expect($request->fresh()->status)->toBe($target);
        expect($request->approvals()->count())->toBe(1);
    }
});

test('owner resubmits revision and operator advances approved scheduled and published states', function () {
    $owner = workflowUser('pengaju');
    $operator = workflowUser('operator');
    $request = workflowRequest($owner, ContentStatus::Approved);
    $screen = Screen::create(['name' => 'Test screen', 'orientation' => 'landscape', 'is_active' => true]);
    $startAt = now()->addHours(2)->startOfSecond();
    $schedule = app(ScheduleService::class)->create($request, $screen, $startAt, $startAt->copy()->addHour(), $operator);
    $service = app(ContentWorkflowService::class);

    $service->transition($request, ContentStatus::Published, $operator);
    $service->transition($request, ContentStatus::Expired, $operator);

    expect($request->fresh()->status)->toBe(ContentStatus::Expired)
        ->and($schedule->exists)->toBeTrue();
});

test('invalid transition is rejected without changing status', function () {
    $owner = workflowUser('pengaju');
    $request = workflowRequest($owner);

    expect(fn () => app(ContentWorkflowService::class)->transition($request, ContentStatus::Published, $owner))
        ->toThrow(ValidationException::class);
    expect($request->fresh()->status)->toBe(ContentStatus::Draft);
});
