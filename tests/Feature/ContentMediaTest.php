<?php

use App\Enums\ContentStatus;
use App\Enums\MediaType;
use App\Models\ContentRequest;
use App\Models\User;
use App\Services\MediaUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
        Role::create(['name' => $role, 'guard_name' => 'web']);
    }
    Storage::fake('media');
});

function mediaTestUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function mediaTestRequest(User $user, ContentStatus $status = ContentStatus::Draft): ContentRequest
{
    return ContentRequest::create([
        'user_id' => $user->id, 'title' => 'Media item', 'status' => $status,
        'requested_start_at' => now()->addDay(), 'requested_end_at' => now()->addDays(2),
    ]);
}

test('valid image upload gets private UUID path and checksum and replacement soft deletes prior asset', function () {
    $request = mediaTestRequest(mediaTestUser('pengaju'));
    $service = app(MediaUploadService::class);
    $first = $service->replace($request, UploadedFile::fake()->image('poster.png')->size(100));
    $second = $service->replace($request, UploadedFile::fake()->image('replacement.png')->size(100));

    expect($first->type)->toBe(MediaType::Image)
        ->and($first->checksum_sha256)->toHaveLength(64)
        ->and($first->path)->toStartWith('content/')
        ->and(basename($first->path))->toMatch('/^[0-9a-f-]{36}\.png$/')
        ->and(Storage::disk('media')->exists($first->path))->toBeTrue()
        ->and($first->fresh()?->deleted_at)->not->toBeNull()
        ->and($second->exists)->toBeTrue();
});

test('upload rejects mismatched content type and excessive size', function () {
    $request = mediaTestRequest(mediaTestUser('pengaju'));
    $service = app(MediaUploadService::class);
    expect(fn () => $service->replace($request, UploadedFile::fake()->createWithContent('pretend.mp4', 'not video')))
        ->toThrow(ValidationException::class);

    config(['media.max_image_mb' => 1]);
    expect(fn () => $service->replace($request, UploadedFile::fake()->image('large.png')->size(2048)))
        ->toThrow(ValidationException::class);
});

test('media route streams private file only to owner and authorized reviewers', function () {
    $owner = mediaTestUser('pengaju');
    $asset = app(MediaUploadService::class)->replace(mediaTestRequest($owner), UploadedFile::fake()->image('poster.png'));

    $this->actingAs(mediaTestUser('pengaju'))->get(route('media.show', $asset))->assertForbidden();
    $this->actingAs($owner)->get(route('media.show', $asset))->assertOk();
    $this->actingAs(mediaTestUser('approver'))->get(route('media.show', $asset))->assertOk();
});

test('media route supports byte range responses', function () {
    $owner = mediaTestUser('pengaju');
    $asset = app(MediaUploadService::class)->replace(mediaTestRequest($owner), UploadedFile::fake()->image('poster.png'));

    $this->actingAs($owner)->withHeader('Range', 'bytes=0-9')->get(route('media.show', $asset))
        ->assertStatus(206)
        ->assertHeader('Accept-Ranges', 'bytes')
        ->assertHeader('Content-Range');
});
