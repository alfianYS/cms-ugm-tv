<?php

namespace App\Providers;

use App\Contracts\SignagePublisher;
use App\Models\Schedule;
use App\Models\Screen;
use App\Policies\SchedulePolicy;
use App\Policies\ScreenPolicy;
use App\Services\FakePublisher;
use App\Services\XiboClient;
use App\Services\XiboPublisher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SignagePublisher::class, function (): SignagePublisher {
            return match (config('signage.driver')) {
                'fake' => new FakePublisher,
                'xibo' => new XiboPublisher($this->app->make(XiboClient::class)),
                default => throw new LogicException('Unsupported signage driver.'),
            };
        });
    }

    public function boot(): void
    {
        Gate::policy(Screen::class, ScreenPolicy::class);
        Gate::policy(Schedule::class, SchedulePolicy::class);
    }
}
