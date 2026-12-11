<?php

namespace App\Providers;

use App\Models\Schedule;
use App\Models\Screen;
use App\Policies\SchedulePolicy;
use App\Policies\ScreenPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Screen::class, ScreenPolicy::class);
        Gate::policy(Schedule::class, SchedulePolicy::class);
    }
}
