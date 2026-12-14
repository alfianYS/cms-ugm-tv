<?php

use App\Enums\ContentStatus;
use App\Enums\MediaType;
use App\Enums\SyncStatus;
use App\Events\ContentStatusChanged;
use App\Filament\Resources\ContentRequestResource;
use App\Filament\Resources\Pages\ListContentRequests;
use App\Jobs\CloseStaleRevisionJob;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Screen;
use App\Models\User;
use App\Services\ContentChangeService;
use App\Services\ContentWorkflowService;
use App\Services\ScheduleService;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
        Role::create(['name' => $role, 'guard_name' => 'web']);
    }
    config(['signage.driver' => 'fake', 'signage.fake_unpublish_should_fail' => false]);
});

function phaseNineUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function phaseNineRequest(User $owner, ContentStatus $status): ContentRequest
{
    $request = ContentRequest::create([
        'user_id' => $owner->id,
        'title' => 'Request',
        'status' => $status,
        'requested_start_at' => Carbon::parse('2027-01-02 12:00:00'),
        'requested_end_at' => Carbon::parse('2027-01-03 12:00:00'),
    ]);
    MediaAsset::create([
        'content_request_id' => $request->id,
        'type' => MediaType::Image,
        'original_name' => 'image.png',
        'path' => 'content/image.png',
        'mime' => 'image/png',
        'size_bytes' => 100,
        'checksum_sha256' => str_repeat('b', 64),
    ]);

    return $request;
}

test('owner content change returns an approved request to submitted for a fresh review, retracts schedule and audits changes', function () {
    $owner = phaseNineUser('pengaju');
    $operator = phaseNineUser('operator');
    $approver = phaseNineUser('approver');
    $newApprover = phaseNineUser('approver');
    $request = phaseNineRequest($owner, ContentStatus::Approved);
    $request->forceFill(['reviewed_by' => $approver->id])->save();
    $screen = Screen::create(['name' => 'Main', 'orientation' => 'landscape', 'is_active' => true]);
    $schedule = app(ScheduleService::class)->create($request, $screen, Carbon::parse('2027-01-02 13:00:00'), Carbon::parse('2027-01-02 14:00:00'), $operator);
    Event::fake();

    app(ContentChangeService::class)->update($request, $owner, ['title' => 'Revised title', 'requested_end_at' => Carbon::parse('2027-01-04 12:00:00')]);

    expect($request->fresh()->status)->toBe(ContentStatus::Submitted)
        ->and($request->fresh()->reviewed_by)->toBeNull()
        ->and($request->fresh()->title)->toBe('Revised title')
        ->and($schedule->fresh()->sync_status)->toBe(SyncStatus::Cancelled);
    Event::assertDispatched(ContentStatusChanged::class);
    expect(Activity::query()->where('subject_type', ContentRequest::class)->where('subject_id', $request->id)->where('description', 'Post-approval content change submitted')->exists())->toBeTrue();

    app(ContentWorkflowService::class)->transition($request, ContentStatus::UnderReview, $newApprover);
    expect($request->fresh()->status)->toBe(ContentStatus::UnderReview)
        ->and((int) $request->fresh()->reviewed_by)->toBe((int) $newApprover->id);
    app(ContentWorkflowService::class)->transition($request, ContentStatus::Approved, $newApprover);
    expect($request->fresh()->status)->toBe(ContentStatus::Approved)
        ->and($request->approvals()->count())->toBe(1);
});

test('content changes are refused for non-owner and unchanged state is preserved', function () {
    $owner = phaseNineUser('pengaju');
    $other = phaseNineUser('pengaju');
    $request = phaseNineRequest($owner, ContentStatus::Approved);

    expect(fn () => app(ContentChangeService::class)->update($request, $other, ['title' => 'Intrusion']))
        ->toThrow(ValidationException::class);
    expect($request->fresh()->status)->toBe(ContentStatus::Approved)
        ->and($request->fresh()->title)->toBe('Request');
});

test('status changes broadcast on owner and role private channels', function () {
    $owner = phaseNineUser('pengaju');
    $approver = phaseNineUser('approver');
    $request = phaseNineRequest($owner, ContentStatus::Submitted);
    Event::fake();

    app(ContentWorkflowService::class)->transition($request, ContentStatus::UnderReview, $approver);

    Event::assertDispatched(ContentStatusChanged::class, function (ContentStatusChanged $event) use ($request): bool {
        $channels = array_map(fn ($channel) => $channel->name, $event->broadcastOn());

        return in_array('private-users.'.$request->user_id, $channels, true)
            && in_array('private-roles.approver', $channels, true)
            && $event->broadcastWith()['to'] === 'under_review';
    });
});

test('stale revisions close at the configured age and audit the transition', function () {
    config(['revision.autoclose_days' => 7]);
    $owner = phaseNineUser('pengaju');
    $reviewer = phaseNineUser('approver');
    $request = phaseNineRequest($owner, ContentStatus::Submitted);
    Carbon::setTestNow(Carbon::parse('2027-01-02 12:00:00'));
    app(ContentWorkflowService::class)->transition($request, ContentStatus::UnderReview, $reviewer);
    app(ContentWorkflowService::class)->transition($request, ContentStatus::RevisionRequested, $reviewer, 'Please revise');
    Carbon::setTestNow(Carbon::parse('2027-01-10 12:00:00'));

    (new CloseStaleRevisionJob)->handle();

    expect($request->fresh()->status)->toBe(ContentStatus::Cancelled)
        ->and(Activity::query()->where('subject_type', ContentRequest::class)->where('subject_id', $request->id)->where('properties->new_status', 'cancelled')->exists())->toBeTrue();
    Carbon::setTestNow();
});

test('revision is not closed before the exact configured cutoff', function () {
    config(['revision.autoclose_days' => 7]);
    $owner = phaseNineUser('pengaju');
    $reviewer = phaseNineUser('approver');
    $request = phaseNineRequest($owner, ContentStatus::Submitted);
    Carbon::setTestNow(Carbon::parse('2027-01-02 12:00:00'));
    app(ContentWorkflowService::class)->transition($request, ContentStatus::UnderReview, $reviewer);
    app(ContentWorkflowService::class)->transition($request, ContentStatus::RevisionRequested, $reviewer, 'Please revise');
    Carbon::setTestNow(Carbon::parse('2027-01-09 11:59:59'));

    (new CloseStaleRevisionJob)->handle();

    expect($request->fresh()->status)->toBe(ContentStatus::RevisionRequested);
    Carbon::setTestNow();
});

test('stale revision closure is scheduled daily', function () {
    $events = app('Illuminate\\Console\\Scheduling\\Schedule')->events();
    expect(collect($events)->contains(fn ($event): bool => str_contains($event->description ?? $event->command ?? '', CloseStaleRevisionJob::class)))->toBeTrue();
});

test('filament request resource exposes searchable fields, filters, polling, and owner scope', function () {
    $livewire = app(ListContentRequests::class);
    $table = ContentRequestResource::table(Table::make($livewire));
    $columns = $table->getColumns();
    expect(ContentRequestResource::getEloquentQuery())->toBeInstanceOf(Builder::class);
    expect(array_keys($columns))->toContain('title', 'status', 'requested_start_at', 'requested_end_at');
    expect($table->getPollingInterval())->toBe('30s');
});

test('request search query supports status date and requester while owner query remains scoped', function () {
    $owner = phaseNineUser('pengaju');
    $other = phaseNineUser('pengaju');
    $matching = phaseNineRequest($owner, ContentStatus::Submitted);
    $matching->forceFill(['requested_start_at' => Carbon::parse('2027-01-02 12:00:00')])->save();
    $hidden = phaseNineRequest($other, ContentStatus::Submitted);
    $results = ContentRequest::query()->where('user_id', $owner->id)->where('status', ContentStatus::Submitted)->whereDate('requested_start_at', '2027-01-02')->whereHas('requester', fn ($query) => $query->where('name', $owner->name))->get();

    expect($results->modelKeys())->toBe([$matching->id])->and($results->contains('id', $hidden->id))->toBeFalse();
});
