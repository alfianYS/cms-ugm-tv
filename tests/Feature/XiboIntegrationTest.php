<?php

use App\Contracts\SignagePublisher;
use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Services\ScreenManagementService;
use App\Services\XiboClient;
use App\Services\XiboPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    config([
        'signage.driver' => 'xibo',
        'services.xibo.base_url' => 'http://xibo.test',
        'services.xibo.client_id' => 'client',
        'services.xibo.client_secret' => 'secret',
    ]);
    Cache::flush();
});

function mockXiboSchedule(): Schedule
{
    $user = User::factory()->create();
    $user->assignRole('admin');
    $request = ContentRequest::create([
        'user_id' => $user->id, 'title' => 'Xibo test', 'status' => ContentStatus::Scheduled,
        'requested_start_at' => now()->addDay(), 'requested_end_at' => now()->addDays(2),
    ]);
    $asset = MediaAsset::create([
        'content_request_id' => $request->id, 'type' => 'image', 'original_name' => 'campaign.png',
        'path' => 'campaign.png', 'mime' => 'image/png', 'size_bytes' => 3, 'checksum_sha256' => str_repeat('b', 64),
    ]);
    Storage::disk('media')->put($asset->path, 'img');
    $screen = Screen::create([
        'name' => 'North', 'xibo_display_id' => '17', 'xibo_display_group_id' => '8',
        'xibo_resolution_id' => '2', 'is_active' => true,
    ]);

    return $request->schedules()->create([
        'screen_id' => $screen->id, 'created_by' => $user->id,
        'start_at' => now()->addHour(), 'end_at' => now()->addHours(2), 'sync_status' => 'pending',
    ]);
}

function authenticateXibo(): void
{
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value', 'expires_in' => 3600]),
    ]);
}

test('Xibo publisher uploads media creates full-screen layout and schedules with swagger form fields', function () {
    $schedule = mockXiboSchedule();
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value', 'expires_in' => 3600]),
        'xibo.test/api/library' => Http::response(['mediaId' => 91]),
        'xibo.test/api/layout/fullscreen' => Http::response(['layoutId' => 63]),
        'xibo.test/api/schedule' => Http::response(['eventId' => 44]),
    ]);

    $publisher = new XiboPublisher(app(XiboClient::class));
    $asset = $schedule->contentRequest->mediaAssets()->firstOrFail();
    $mediaId = $publisher->uploadMedia($asset);
    $schedule->forceFill(['xibo_media_id' => $mediaId])->save();
    $result = $publisher->publish($schedule);

    expect($result->layoutId)->toBe('63')->and($result->eventId)->toBe('44');
    expect($schedule->fresh()->xibo_media_id)->toBe('91')
        ->and($schedule->fresh()->xibo_layout_id)->toBe('63')
        ->and($schedule->fresh()->xibo_event_id)->toBe('44');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/layout/fullscreen')
        && $request['id'] === 91 && $request['type'] === 'media');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/schedule')
        && $request['eventTypeId'] === 1 && $request['campaignId'] === 63
        && $request['displayGroupIds'] === [8] && isset($request['fromDt'], $request['toDt']));
    expect(Activity::query()->where('subject_type', Schedule::class)->where('subject_id', $schedule->id)
        ->where('description', 'Schedule synchronized to Xibo')->exists())->toBeTrue();
    expect(Activity::query()->where('subject_type', MediaAsset::class)->where('description', 'Media uploaded to Xibo')->exists())->toBeTrue();
});

test('Xibo publication retry resumes using persisted media layout and event identifiers', function () {
    $schedule = mockXiboSchedule();
    $schedule->forceFill(['xibo_media_id' => '91', 'xibo_layout_id' => '63', 'xibo_event_id' => '44'])->save();
    authenticateXibo();
    $publisher = new XiboPublisher(app(XiboClient::class));
    $result = $publisher->publish($schedule);
    expect($result->layoutId)->toBe('63')->and($result->eventId)->toBe('44');
    Http::assertNotSent(fn ($request) => in_array(parse_url($request->url(), PHP_URL_PATH), ['/api/library', '/api/layout/fullscreen', '/api/schedule'], true));
});

test('Xibo unpublish removes event and layout but not media and audits the withdrawal', function () {
    $schedule = mockXiboSchedule();
    $schedule->forceFill(['xibo_media_id' => '91', 'xibo_layout_id' => '63', 'xibo_event_id' => '44'])->save();
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/schedule/44' => Http::response([], 204),
        'xibo.test/api/layout/63' => Http::response([], 204),
    ]);
    (new XiboPublisher(app(XiboClient::class)))->unpublish($schedule);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/schedule/44'));
    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/layout/63'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/library/91'));
    expect(Activity::query()->where('subject_type', Schedule::class)->where('subject_id', $schedule->id)
        ->where('description', 'Schedule withdrawn from Xibo')->exists())->toBeTrue();
});

test('Xibo token is cached and renewed after API unauthorized response', function () {
    Http::fakeSequence()
        ->push(['access_token' => 'old-token'], 200)
        ->push([], 401)
        ->push(['access_token' => 'new-token'], 200)
        ->push([], 200);
    $client = app(XiboClient::class);
    $client->send('get', '/display');
    expect(Cache::get('xibo.api_token'))->toBe('new-token');
});

test('OAuth rejection is returned as a failure without leaking credentials', function () {
    Http::fake(['xibo.test/api/authorize/access_token' => Http::response(['error' => 'invalid_client'], 401)]);
    try {
        app(XiboClient::class)->send('get', '/display');
        test()->fail('Expected OAuth failure.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain('OAuth token request failed')
            ->not->toContain('secret');
    }
});

test('Xibo API server errors are surfaced and never treated as success', function () {
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/display' => Http::response(['message' => 'unavailable'], 503),
    ]);
    expect(fn () => app(XiboClient::class)->send('get', '/display'))
        ->toThrow(RuntimeException::class, 'Xibo API request failed (503)');
});

test('Xibo client surfaces a transport timeout without retrying it', function () {
    $displayAttempts = 0;
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/display' => function () use (&$displayAttempts) {
            $displayAttempts++;
            throw new ConnectionException('timed out');
        },
    ]);

    expect(fn () => app(XiboClient::class)->send('get', '/display'))
        ->toThrow(ConnectionException::class, 'timed out');
    expect($displayAttempts)->toBe(1);
    Http::assertSentCount(1);
});

test('reconciliation reports missing and orphan events without deleting remote objects', function () {
    $schedule = mockXiboSchedule();
    $schedule->forceFill(['sync_status' => 'synced', 'xibo_event_id' => 'remote-missing'])->save();
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/schedule' => Http::response([['eventId' => 'orphan-88']]),
    ]);
    $this->artisan('xibo:reconcile')->assertExitCode(0)->expectsOutputToContain('remote-missing')->expectsOutputToContain('orphan-88');
    Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
    expect(Activity::query()->where('description', 'Xibo reconciliation completed')->exists())->toBeTrue();
});

test('reconciliation logs API failure and returns a command failure', function () {
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/schedule' => Http::response([], 500),
    ]);
    $this->artisan('xibo:reconcile')->assertExitCode(1)->expectsOutputToContain('Xibo reconciliation failed');
    expect(Activity::query()->where('description', 'Xibo reconciliation failed')->exists())->toBeTrue();
});

test('screen sync imports display fields and command records actor and activity', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/display' => Http::response([[
            'displayId' => 17, 'display' => 'Lobby screen', 'displayGroupId' => 8,
            'loggedIn' => 1, 'orientation' => 'portrait', 'resolution' => '1080x1920',
        ]]),
        'xibo.test/api/displaygroup' => Http::response([['displayGroupId' => 8, 'displays' => [['displayId' => 17]]]]),
    ]);
    $this->artisan('xibo:sync-screens')->assertExitCode(0)->expectsOutputToContain('1 screens synchronized');
    $screen = Screen::query()->where('xibo_display_id', '17')->firstOrFail();
    expect($screen->name)->toBe('Lobby screen')->and($screen->xibo_display_group_id)->toBe('8');
    expect(Activity::query()->where('description', 'Screens synchronized from signage provider')->where('causer_id', $admin->id)->exists())->toBeTrue();
    expect(Activity::query()->where('description', 'Screen synchronized from Xibo')->where('subject_id', $screen->id)->exists())->toBeTrue();
});

test('screen sync reports remote API failure and audits it', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/display' => Http::response([], 502),
    ]);
    expect(fn () => app(ScreenManagementService::class)->syncFromXibo($admin, app(SignagePublisher::class)))
        ->toThrow(RuntimeException::class);
    expect(Activity::query()->where('description', 'Screen synchronization failed')->where('causer_id', $admin->id)->exists())->toBeTrue();
});

test('display listing returns normalized online and resolution data', function () {
    Http::fake([
        'xibo.test/api/authorize/access_token' => Http::response(['access_token' => 'token-value']),
        'xibo.test/api/display' => Http::response([[
            'displayId' => 31, 'display' => 'Atrium', 'displayGroupId' => 4,
            'loggedIn' => 1, 'resolution' => '1920x1080',
        ]]),
    ]);
    expect((new XiboPublisher(app(XiboClient::class)))->listDisplays())->toBe([
        ['display_id' => '31', 'display_group_id' => '4', 'name' => 'Atrium', 'online' => true, 'width' => null, 'height' => null],
    ]);
});
