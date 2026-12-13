<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:queue-deadline-alerts')->hourly();

