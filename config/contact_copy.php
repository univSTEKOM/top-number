<?php

return [
    'prepare_per_minute' => 10,
    'attempt_per_minute' => 30,
    'complete_per_minute' => 120,
    'cancel_per_minute' => 30,
    'admin_per_minute' => 30,
    // Repeated cancellations trigger review; they never trigger automatic expiry.
    'cancellations_before_review' => 3,
    'monitor_window_minutes' => 60,
];
