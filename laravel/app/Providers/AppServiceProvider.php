<?php

namespace App\Providers;

use App\Services\CollectionHeartbeatRecorder;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Queue::before(function (JobProcessing $event): void {
            app(CollectionHeartbeatRecorder::class)->touch('worker', [
                'job' => $event->job->resolveName(),
            ]);
        });
    }
}
