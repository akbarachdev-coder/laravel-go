<?php

namespace App\Console;

use Illuminate\Foundation\Console\Kernel as Kernel;
use Illuminate\Contracts\Console\Kernel as KernelContract;

/**
 * The application's console kernel.
 *
 * This class is responsible for scheduling background tasks, queued job
 * processing, and other console-based operations.
 */
class Kernel extends Foundation\Kernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * This method is called within the hourly "schedule:run" Artisan command.
     * Here you can schedule the monitor dispatch command to run at regular intervals.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule  The schedule instance
     * @return void
     */
    protected function schedule(\Illuminate\Console\Scheduling\Schedule $schedule)
    {
        // Schedule the monitor dispatch command to run every minute
        // This aligns with the PRD's requirement for atomic scheduler every menit/detik
        $schedule->command('monitors:dispatch')
            ->everyMinute()
            ->withoutOverlapping()
            ->on('monitor'); // Run on the monitoring queue
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        require base_path('routes/console.php');
    }
}