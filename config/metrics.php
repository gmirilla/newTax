<?php

return [
    // Day boundaries for the digest. The app itself runs on UTC.
    'timezone'              => 'Africa/Lagos',

    'trial_expiry_days'     => 3,
    'renewal_due_days'      => 7,

    // More than this many server errors inside the alert window raises an "error_spike".
    'error_spike_threshold' => 10,

    'error_retention_days'  => 90,
];
