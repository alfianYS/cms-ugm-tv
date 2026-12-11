<?php

namespace App\Console\Commands;

use App\Contracts\SignagePublisher;
use App\Models\User;
use App\Services\ScreenManagementService;
use Illuminate\Console\Command;
use Throwable;

class SyncScreens extends Command
{
    protected $signature = 'xibo:sync-screens';

    protected $description = 'Synchronize registered Xibo displays into the local screen registry.';

    public function handle(SignagePublisher $publisher): int
    {
        $admin = User::query()->role('admin')->first();
        if (! $admin) {
            $this->error('An admin account is required to attribute the screen synchronization.');

            return self::FAILURE;
        }
        try {
            $screens = app(ScreenManagementService::class)->syncFromXibo($admin, $publisher);
            $this->info(count($screens).' screens synchronized.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
