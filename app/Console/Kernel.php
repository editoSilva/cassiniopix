<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Cobre os avisos da DigitoPay que se perderem
        $schedule->command('digitopay:sync')->everyFiveMinutes()->withoutOverlapping();

        $schedule->command('fechamento:diario')->dailyAt('00:10');
        // Cobre os avisos da Meta que se perderem
        $schedule->command('meta:modelos')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
        $schedule->command('meta:enviar')->everyMinute()->withoutOverlapping(10)->runInBackground();
        $schedule->command('whatsapp:enviar')->everyMinute()->withoutOverlapping(10)->runInBackground();
        $schedule->command('ia:avaliar')->hourly()->between('9:00', '20:00')->withoutOverlapping(60)->runInBackground();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
