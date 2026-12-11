<?php

use App\Enums\ContentStatus;
use App\Filament\Pages\ReviewQueue;
use App\Models\ContentRequest;
use App\Models\User;
use App\Services\ContentWorkflowService;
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

function reviewerUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function requestForReview(User $owner, ContentStatus $status = ContentStatus::Submitted, ?User $reviewer = null): ContentRequest
{
    return ContentRequest::create([
        'user_id' => $owner->id,
        'title' => 'Review item',
        'status' => $status,
        'requested_start_at' => now()->addDay(),
        'requested_end_at' => now()->addDays(2),
        'reviewed_by' => $reviewer?->id,
    ]);
}

test('reviewer claims a submission and only assigned reviewer can decide', function () {
    $owner = reviewerUser('pengaju');
    $approver = reviewerUser('approver');
    $otherApprover = reviewerUser('approver');
    $request = requestForReview($owner);
    $workflow = app(ContentWorkflowService::class);

    $workflow->transition($request, ContentStatus::UnderReview, $approver);
    expect($request->fresh()->reviewed_by)->toBe($approver->id);
    expect(fn () => $workflow->transition($request->fresh(), ContentStatus::Approved, $otherApprover))
        ->toThrow(ValidationException::class);
});

test('approver makes a three-way decision, records its note and audit entry', function () {
    foreach ([ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested] as $outcome) {
        $owner = reviewerUser('pengaju');
        $approver = reviewerUser('approver');
        $request = requestForReview($owner, ContentStatus::UnderReview, $approver);
        $workflow = app(ContentWorkflowService::class);
        $note = $outcome === ContentStatus::Approved ? null : 'Mohon tindak lanjuti catatan ini';

        if ($note !== null) {
            expect(fn () => $workflow->transition($request, $outcome, $approver))->toThrow(ValidationException::class);
        }
        $workflow->transition($request, $outcome, $approver, $note);
        $approval = $request->approvals()->firstOrFail();
        $activity = Activity::query()->where('subject_id', $request->id)->latest('id')->firstOrFail();

        expect($request->fresh()->status)->toBe($outcome)
            ->and($approval->decision->value)->toBe($outcome->value)
            ->and($approval->note)->toBe($note)
            ->and($approval->decider->is($approver))->toBeTrue()
            ->and($activity->causer_id)->toBe($approver->id)
            ->and($activity->properties->get('new_status'))->toBe($outcome->value);
    }
});

test('request owner cannot approve their own request', function () {
    $owner = reviewerUser('pengaju');
    $owner->assignRole('approver');
    $request = requestForReview($owner, ContentStatus::UnderReview, $owner);

    expect(fn () => app(ContentWorkflowService::class)->transition($request, ContentStatus::Approved, $owner))
        ->toThrow(ValidationException::class);
});

test('reviewer or admin releases work to the submission queue', function () {
    $owner = reviewerUser('pengaju');
    $approver = reviewerUser('approver');
    $admin = reviewerUser('admin');
    $request = requestForReview($owner, ContentStatus::UnderReview, $approver);
    $workflow = app(ContentWorkflowService::class);

    $workflow->transition($request, ContentStatus::Submitted, $approver);
    expect($request->fresh()->status)->toBe(ContentStatus::Submitted)
        ->and($request->fresh()->reviewed_by)->toBeNull();

    $workflow->transition($request->fresh(), ContentStatus::UnderReview, $approver);
    $workflow->transition($request->fresh(), ContentStatus::Submitted, $admin);
    expect($request->fresh()->reviewed_by)->toBeNull();
});

test('review queue is only accessible to approvers', function () {
    $page = ReviewQueue::class;
    expect($page::canAccess())->toBeFalse();
    $this->actingAs(reviewerUser('approver'));
    expect($page::canAccess())->toBeTrue();
});
