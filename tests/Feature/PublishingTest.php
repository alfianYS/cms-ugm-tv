<?php

use App\Contracts\SignagePublisher;
use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Jobs\ExpireContentJob;
use App\Jobs\PublishScheduleJob;
use App\Jobs\UnpublishScheduleJob;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Services\ContentWorkflowService;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
        Role::create(['name' => $role, 'guard_name' => 'web']);
    }
    config(['signage.driver' => 'fake', 'signage.fake_should_fail' => false, 'signage.fake_unpublish_should_fail' => false]);
});

function publishingUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function publishingSchedule(User $operator, ContentStatus $status = ContentStatus::Approved, ?Carbon $start = null, ?Carbon $end = null): Schedule
{
    $owner = publishingUser('pengaju');
    $request = ContentRequest::create([
        'user_id' => $owner->id, 'title' => 'Publishable content', 'status' => $status,
        'requested_start_at' => now()->addDay(), 'requested_end_at' => now()->addDays(2),
    ]);
    MediaAsset::create([
        'content_request_id' => $request->id, 'type' => 'image', 'original_name' => 'slide.png',
        'path' => 'content/slide.png', 'mime' => 'image/png', 'size_bytes' => 100,
        'checksum_sha256' => str_repeat('a', 64),
    ]);
    $screen = Screen::create(['name' => 'Main Screen', 'orientation' => 'landscape', 'is_active' => true]);
    $schedule = $request->schedules()->create([
        'screen_id' => $screen->id, 'start_at' => $start ?? now()->addHour(),
        'end_at' => $end ?? now()->addHours(3), 'created_by' => $operator->id,
        'sync_status' => SyncStatus::Pending, 'sync_attempts' => 0,
    ]);
    if ($status === ContentStatus::Approved || $status === ContentStatus::Expired) {
        app(ContentWorkflowService::class)->transition($request, ContentStatus::Scheduled, $operator);
    }

    return $schedule->fresh();
}

test('fake publisher completes publication and records limitation that playback is not validated', function () {
    $operator = publishingUser('operator');
    $schedule = publishingSchedule($operator);
    Bus::fake();
    app(ScheduleService::class)->publish($schedule, $operator);
    Bus::assertDispatched(PublishScheduleJob::class);

    (new PublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    $schedule->refresh();
    expect($schedule->sync_status)->toBe(SyncStatus::Synced)
        ->and($schedule->xibo_media_id)->toStartWith('fake-media-')
        ->and($schedule->xibo_layout_id)->toStartWith('fake-layout-')
        ->and($schedule->xibo_event_id)->toStartWith('fake-event-')
        ->and($schedule->contentRequest->status)->toBe(ContentStatus::Published);
    expect(Activity::where('subject_type', Schedule::class)->where('subject_id', $schedule->id)->where('description', 'Fake publication completed; playback was not validated.')->exists())->toBeTrue();
    expect(Activity::where('subject_type', Schedule::class)->where('subject_id', $schedule->id)->where('description', 'Schedule published')->where('properties->playback_validated', false)->exists())->toBeTrue();
});

test('publication failure is marked failed and can be retried without duplicate fake objects', function () {
    $operator = publishingUser('operator');
    $schedule = publishingSchedule($operator);
    config(['signage.fake_should_fail' => true]);
    try {
        (new PublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    } catch (RuntimeException) {
    }
    expect($schedule->fresh()->sync_status)->toBe(SyncStatus::Failed)
        ->and($schedule->fresh()->last_error)->not->toBeNull()
        ->and($schedule->fresh()->contentRequest->status)->toBe(ContentStatus::Scheduled);

    config(['signage.fake_should_fail' => false]);
    (new PublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    $firstMediaId = $schedule->fresh()->xibo_media_id;
    (new PublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    expect($schedule->fresh()->sync_status)->toBe(SyncStatus::Synced)
        ->and($schedule->fresh()->xibo_media_id)->toBe($firstMediaId)
        ->and(Activity::where('subject_type', Schedule::class)->where('subject_id', $schedule->id)->where('description', 'Schedule publication attempt failed')->exists())->toBeTrue();
});

test('failed queued job remains failed after all retry attempts', function () {
    $operator = publishingUser('operator');
    $schedule = publishingSchedule($operator);
    $exception = new RuntimeException('persistent failure');
    (new PublishScheduleJob($schedule->id))->failed($exception);
    expect($schedule->fresh()->sync_status)->toBe(SyncStatus::Failed)
        ->and($schedule->fresh()->last_error)->toBe('persistent failure');
});

test('expiry job transitions published content at the fixed end timestamp and preserves audit', function () {
    $operator = publishingUser('operator');
    $end = Carbon::parse('2026-12-12 12:00:00');
    Carbon::setTestNow($end->copy()->addSecond());
    $schedule = publishingSchedule($operator, ContentStatus::Scheduled, $end->copy()->subHour(), $end);
    $schedule->forceFill(['sync_status' => SyncStatus::Synced])->save();
    app(ContentWorkflowService::class)->transition($schedule->contentRequest, ContentStatus::Published, $operator);

    (new ExpireContentJob)->handle();
    expect($schedule->contentRequest->fresh()->status)->toBe(ContentStatus::Expired);
    expect(Activity::where('subject_type', Schedule::class)->where('subject_id', $schedule->id)->where('description', 'Scheduled content expired')->exists())->toBeTrue();
    Carbon::setTestNow();
});

test('expiry job does not expire until exact end timestamp is reached', function () {
    $operator = publishingUser('operator');
    $end = Carbon::parse('2026-12-12 12:00:00');
    Carbon::setTestNow($end->copy()->subSecond());
    $schedule = publishingSchedule($operator, ContentStatus::Scheduled, $end->copy()->subHour(), $end);
    $schedule->forceFill(['sync_status' => SyncStatus::Synced])->save();
    app(ContentWorkflowService::class)->transition($schedule->contentRequest, ContentStatus::Published, $operator);

    (new ExpireContentJob)->handle();
    expect($schedule->contentRequest->fresh()->status)->toBe(ContentStatus::Published);
    Carbon::setTestNow();
});

test('operator cancellation restores approved status and schedules fake unpublish for published content', function () {
    $operator = publishingUser('operator');
    $schedule = publishingSchedule($operator);
    $schedule->forceFill(['sync_status' => SyncStatus::Synced])->save();
    app(ContentWorkflowService::class)->transition($schedule->contentRequest, ContentStatus::Published, $operator);
    Bus::fake();

    app(ScheduleService::class)->cancel($schedule, $operator);
    Bus::assertDispatched(UnpublishScheduleJob::class);
    expect($schedule->fresh()->sync_status)->toBe(SyncStatus::Cancelled)
        ->and($schedule->fresh()->contentRequest->status)->toBe(ContentStatus::Approved);

    (new UnpublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    expect(Activity::where('subject_type', Schedule::class)->where('subject_id', $schedule->id)->where('description', 'Fake publication withdrawn; playback was not validated.')->exists())->toBeTrue();
});

test('withdrawal failure is visible and can be retried', function () {
    $operator = publishingUser('operator');
    $schedule = publishingSchedule($operator);
    $schedule->forceFill(['sync_status' => SyncStatus::Synced])->save();
    config(['signage.fake_unpublish_should_fail' => true]);
    try {
        (new UnpublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    } catch (RuntimeException) {
    }
    expect($schedule->fresh()->sync_status)->toBe(SyncStatus::Failed)
        ->and($schedule->fresh()->last_error)->not->toBeNull();

    config(['signage.fake_unpublish_should_fail' => false]);
    (new UnpublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    expect($schedule->fresh()->sync_status)->toBe(SyncStatus::Cancelled);
});

test('only operator can queue publication', function () {
    $schedule = publishingSchedule(publishingUser('operator'));
    expect(fn () => app(ScheduleService::class)->publish($schedule, publishingUser('approver')))->toThrow(ValidationException::class);
});

test('expired content must be scheduled anew before it can be published again', function () {
    $operator = publishingUser('operator');
    $schedule = publishingSchedule($operator, ContentStatus::Expired);
    expect($schedule->contentRequest->fresh()->status)->toBe(ContentStatus::Scheduled);
    (new PublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class));
    expect($schedule->contentRequest->fresh()->status)->toBe(ContentStatus::Published);
});
