<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('notifications:dispatch-due')->everyMinute()->withoutOverlapping();
Schedule::command('wallets:audit')->dailyAt('01:00');
Schedule::command('uploads:prune')->dailyAt('02:00');
