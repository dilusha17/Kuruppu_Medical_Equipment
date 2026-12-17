<?php

return [

    // Most emails one daily run may send, to stay within the mail provider's limit.
    'per_run' => (int) env('REMINDERS_PER_RUN', 100),

    // Pause between two emails, in milliseconds.
    'delay_ms' => (int) env('REMINDERS_DELAY_MS', 1000),

];
