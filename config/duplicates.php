<?php

return [
    'name_weight' => (float) env('DUPLICATE_NAME_WEIGHT', 0.70),
    'phone_weight' => (float) env('DUPLICATE_PHONE_WEIGHT', 0.30),
    'review_threshold' => (float) env('DUPLICATE_REVIEW_THRESHOLD', 85.0),
];
