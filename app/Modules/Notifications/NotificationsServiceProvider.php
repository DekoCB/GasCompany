<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Modules\Notifications\Console\SendRemindersCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Solo se registra si el módulo está habilitado (config/modules.php). */
class NotificationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendRemindersCommand::class]);
        }

        // El comando revisa por sí mismo el parámetro notifications.auto_enabled.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('erp:send-reminders')->dailyAt('08:00')->withoutOverlapping();
        });
    }
}
