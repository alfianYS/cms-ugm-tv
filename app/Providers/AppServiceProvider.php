<?php

namespace App\Providers;

use App\Contracts\SignagePublisher;
use App\Models\Schedule;
use App\Models\Screen;
use App\Policies\SchedulePolicy;
use App\Policies\ScreenPolicy;
use App\Services\FakePublisher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SignagePublisher::class, function (): SignagePublisher {
            if (config('signage.driver') !== 'fake') {
                throw new LogicException('Only the fake signage driver is implemented in phase 6.');
            }

            return new FakePublisher;
        });
    }

    public function boot(): void
    {
        Gate::policy(Screen::class, ScreenPolicy::class);
        Gate::policy(Schedule::class, SchedulePolicy::class);
    }
}
