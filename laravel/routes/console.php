<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('radar:collect discovery --sync')->dailyAt('02:00');
Schedule::command('radar:collect refresh --sync')->dailyAt('03:00');
Schedule::command('radar:collect releases --sync')->dailyAt('04:00');
Schedule::command('radar:collect webxr --sync')->dailyAt('05:00');
