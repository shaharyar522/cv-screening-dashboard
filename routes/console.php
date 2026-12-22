<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('cv:cleanup')->hourly()->withoutOverlapping();
Schedule::command('cv:refresh')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('cv:retention')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('auth:clear-resets')->daily();
