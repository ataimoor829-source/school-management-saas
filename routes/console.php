<?php

use Illuminate\Support\Facades\Schedule;

// Challans past their due date become "overdue" (runs per school, in Pakistan time).
Schedule::command('fees:mark-overdue')->dailyAt('00:15')->timezone('Asia/Karachi')->withoutOverlapping();

// Keep the database queue tidy.
Schedule::command('queue:prune-batches --hours=168 --unfinished=168')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();
