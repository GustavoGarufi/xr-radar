<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('radar:dispatch')->everyMinute();
Schedule::command('radar:recover')->everyMinute();
