<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('radar:collect discovery --trigger=schedule')->dailyAt('02:00');
Schedule::command('radar:collect refresh --trigger=schedule')->dailyAt('03:00');
Schedule::command('radar:collect releases --trigger=schedule')->dailyAt('04:00');
Schedule::command('radar:collect webxr --trigger=schedule')->dailyAt('05:00');
Schedule::command('radar:recover')->everyMinute();
