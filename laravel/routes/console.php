<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('radar:dispatch')->everyMinute();
Schedule::command('radar:recover')->everyMinute();
Schedule::command('radar:observe-catalog --history')->dailyAt('05:30');
